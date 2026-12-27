<?php

/*
 *  _   _           _
 * | \ | | _____  _| |_   _
 * |  \| |/ _ \ \/ / | | | |
 * | |\  |  __/>  <| | |_| |
 * |_| \_|\___/_/\_\_|\__, |
 *                    |___/
 *
 * Nexly - A modern PocketMine-MP framework for custom blocks and items.
 *
 * This project is free software: you can redistribute it and/or modify
 * it under the terms of the Apache License, Version 2.0 as published by
 * the Apache Software Foundation.
 *
 * @author Zwuiix-cmd
 * @link   https://github.com/Zwuiix-cmd/Nexly
 *
 *
 */

declare(strict_types=1);

namespace Nexly\Blocks\Redstone;

use Closure;
use InvalidArgumentException;
use Nexly\Blocks\Components\BlockComponentIds;
use Nexly\Blocks\Components\Types\MovementType;
use Nexly\Blocks\Components\Types\StickyType;
use Nexly\Mappings\BlockMappings;
use pocketmine\block\Air;
use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\Slime;
use pocketmine\block\UnknownBlock;
use pocketmine\math\AxisAlignedBB;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\nbt\tag\CompoundTag;
use function array_key_exists;
use function array_values;
use function count;
use function usort;

/**
 * Plans changes against a block snapshot. Callers may supply an extra veto for protected volumes.
 *
 * @phpstan-type Cell array{position: Vector3, block: Block}
 * @phpstan-type Move array{from: Vector3, to: Vector3, block: Block}
 * @phpstan-type Plan array{head: Cell, moves: list<Move>, popped: list<Cell>}
 */
final class PistonPlanner
{
	private const PUSH_LIMIT = 12;

	/** @var array<string, Block|null> */
	private array $blocks = [];
	/** @phpstan-var array<string, Move> */
	private array $moves = [];
	/** @phpstan-var array<string, Cell> */
	private array $popped = [];

	/**
	 * @param Closure(int, int, int) : ?Block      $blockAt
	 * @param (Closure(AxisAlignedBB) : bool)|null $hasEntityCollision
	 */
	private function __construct(
		private Vector3 $base,
		private Vector3 $head,
		private int $motion,
		private bool $extending,
		private Closure $blockAt,
		private ?Closure $hasEntityCollision,
		private ?int $honeyTypeId
	) {}

	/**
	 * Facing points from the base toward the head.
	 * The reader returns Air for empty cells and null for unavailable cells, including out-of-bounds terrain or untracked tiles.
	 *
	 * @param Closure(int, int, int) : ?Block      $blockAt
	 * @param (Closure(AxisAlignedBB) : bool)|null $hasEntityCollision
	 * @phpstan-return Plan|null
	 */
	public static function planExtension(
		Vector3 $base,
		int $facing,
		Closure $blockAt,
		?Closure $hasEntityCollision = null,
		?int $honeyTypeId = null
	) : ?array {
		$base = self::basePosition($base, $facing);
		$head = $base->getSide($facing);
		$planner = new self($base, $head, $facing, true, $blockAt, $hasEntityCollision, $honeyTypeId);
		$previous = $planner->read($head);
		if ($previous === null || !$planner->visit($head) || !$planner->motionIsClear()) {
			return null;
		}
		if ($hasEntityCollision !== null && $hasEntityCollision(AxisAlignedBB::one()->offset($head->x, $head->y, $head->z))) {
			return null;
		}
		return $planner->result($previous);
	}

	/**
	 * The caller supplies the expected head state belonging to this actuator. A blocked pull still retracts the head.
	 *
	 * @param Closure(int, int, int) : ?Block      $blockAt
	 * @param (Closure(AxisAlignedBB) : bool)|null $hasEntityCollision
	 * @phpstan-return Plan|null
	 */
	public static function planRetraction(
		Vector3 $base,
		int $facing,
		bool $sticky,
		Block $expectedHead,
		Closure $blockAt,
		?Closure $hasEntityCollision = null,
		?int $honeyTypeId = null
	) : ?array {
		$base = self::basePosition($base, $facing);
		$head = $base->getSide($facing);
		$planner = new self($base, $head, Facing::opposite($facing), false, $blockAt, $hasEntityCollision, $honeyTypeId);
		$previous = $planner->read($head);
		if ($previous === null || $previous instanceof Air || !$previous->isSameState($expectedHead)) {
			return null;
		}
		if ($sticky && $planner->visit($head->getSide($facing)) && $planner->motionIsClear()) {
			return $planner->result($previous);
		}
		return ['head' => ['position' => $head, 'block' => clone $previous], 'moves' => [], 'popped' => []];
	}

	private static function basePosition(Vector3 $base, int $facing) : Vector3
	{
		if (!isset(Facing::OFFSET[$facing])) {
			throw new InvalidArgumentException('Piston facing must be a cardinal block face');
		}
		return $base->floor();
	}

	private static function key(Vector3 $position) : string
	{
		return $position->x . ':' . $position->y . ':' . $position->z;
	}

	private function read(Vector3 $position) : ?Block
	{
		$key = self::key($position);
		if (!array_key_exists($key, $this->blocks)) {
			$this->blocks[$key] = ($this->blockAt)($position->getFloorX(), $position->getFloorY(), $position->getFloorZ());
		}
		return $this->blocks[$key];
	}

	private function visit(Vector3 $position, ?int $adhesive = null) : bool
	{
		if ($position->equals($this->base)) {
			return $adhesive !== null;
		}
		if (!$this->extending && $position->equals($this->head)) {
			return true;
		}

		$key = self::key($position);
		if (isset($this->moves[$key]) || isset($this->popped[$key])) {
			return true;
		}
		$block = $this->read($position);
		if ($block === null) {
			return false;
		}
		if ($block instanceof Air) {
			return true;
		}

		$component = BlockMappings::getInstance()->getStateComponent($block, BlockComponentIds::MOVABLE);
		$rules = $component instanceof CompoundTag ? $component : null;
		$reaction = self::movement($block, $rules);
		$stickyType = $reaction === MovementType::PUSH_PULL ? $this->adhesive($block, $rules) : null;
		if ($adhesive !== null && ($reaction !== MovementType::PUSH_PULL || ($stickyType !== null && $stickyType !== $adhesive))) {
			return true;
		}
		if ($reaction === MovementType::POPPED && $this->extending) {
			$this->popped[$key] = ['position' => $position, 'block' => clone $block];
			return true;
		}
		if ($reaction !== MovementType::PUSH_PULL && !($reaction === MovementType::PUSH && $this->extending)) {
			return false;
		}
		if (count($this->moves) >= self::PUSH_LIMIT) {
			return false;
		}

		$destination = $position->getSide($this->motion);
		$this->moves[$key] = ['from' => $position, 'to' => $destination, 'block' => clone $block];
		if (!$this->visit($destination)) {
			return false;
		}
		if ($stickyType !== null) {
			foreach (Facing::ALL as $face) {
				if ($face !== $this->motion && !$this->visit($position->getSide($face), $stickyType)) {
					return false;
				}
			}
		}
		return true;
	}

	private static function movement(Block $block, ?CompoundTag $rules) : ?string
	{
		if ($block instanceof UnknownBlock || $block instanceof NexlyPiston || $block instanceof NexlyPistonHead || !$block->getBreakInfo()->isBreakable()) {
			return MovementType::IMMOVABLE;
		}
		if ($block->getIdInfo()->getTileClass() !== null) {
			$movement = $rules?->getString("movement_type", MovementType::PUSH_PULL) ?? MovementType::PUSH_PULL;
			if (($movement !== MovementType::PUSH && $movement !== MovementType::PUSH_PULL)
				|| PistonContainers::movable($block) === null) {
				return MovementType::IMMOVABLE;
			}
			return $movement;
		}
		return match ($block->getTypeId()) {
			BlockTypeIds::OBSIDIAN,
			BlockTypeIds::CRYING_OBSIDIAN,
			BlockTypeIds::RESPAWN_ANCHOR,
			BlockTypeIds::REINFORCED_DEEPSLATE,
			BlockTypeIds::BARRIER,
			BlockTypeIds::LIGHT => MovementType::IMMOVABLE,
			BlockTypeIds::HEAVY_CORE => MovementType::PUSH,
			default => $rules?->getString("movement_type", MovementType::PUSH_PULL) ?? MovementType::from($block)
		};
	}

	private function adhesive(Block $block, ?CompoundTag $rules) : ?int
	{
		$type = $block->getTypeId();
		if ($type === $this->honeyTypeId) {
			return $type;
		}
		if ($block instanceof Slime && ($rules === null || $rules->getString("sticky", StickyType::NONE) === StickyType::SAME)) {
			return BlockTypeIds::SLIME;
		}
		return $rules?->getString("sticky", StickyType::NONE) === StickyType::SAME ? $type : null;
	}

	private function motionIsClear() : bool
	{
		if ($this->hasEntityCollision === null) {
			return true;
		}
		foreach ($this->moves as ['from' => $from, 'block' => $block]) {
			$position = $block->getPosition();
			foreach ($block->getCollisionBoxes() as $box) {
				$swept = $box->offsetCopy($from->x - $position->x, $from->y - $position->y, $from->z - $position->z);
				$swept->extend($this->motion, 1);
				if (($this->hasEntityCollision)($swept)) {
					return false;
				}
			}
		}
		return true;
	}

	/** @phpstan-return Plan */
	private function result(Block $previous) : array
	{
		$moves = array_values($this->moves);
		$motion = new Vector3(...Facing::OFFSET[$this->motion]);
		usort($moves, static fn(array $a, array $b) : int => $b['from']->dot($motion) <=> $a['from']->dot($motion));
		return [
			'head' => ['position' => $this->head, 'block' => clone $previous],
			'moves' => $moves,
			'popped' => array_values($this->popped)
		];
	}
}
