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
use pocketmine\block\Block;
use pocketmine\block\Slime;
use pocketmine\entity\Entity;
use pocketmine\entity\object\Painting;
use pocketmine\math\Axis;
use pocketmine\math\AxisAlignedBB;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\MovePlayerPacket;
use pocketmine\player\Player;
use pocketmine\world\World;
use function abs;
use function floor;
use function max;
use function min;
use function spl_object_id;

/**
 * @internal Resolve the leading surfaces of a single piston stroke, once per entity.
 */
final class PistonDisplacement
{
	/** @var array<int, array{Entity, AxisAlignedBB, int, float, bool}> */
	private array $contacts = [];
	/** @var array<int, true> Destination cells occupied by this stroke. */
	private array $moving = [];

	private function __construct(private World $world) {}

	/** @param list<array{from: Vector3, to: Vector3, block: Block}> $moves */
	public static function collect(World $world, Vector3 $base, int $facing, bool $extending, array $moves) : self
	{
		$self = new self($world);
		$opposite = Facing::opposite($facing);
		$direction = $extending ? $facing : $opposite;
		$body = AxisAlignedBB::one()->offset($base->x, $base->y, $base->z);
		if ($extending) {
			$self->moving[self::key($base->getSide($facing))] = true;
			$self->sweep($body->offsetTowards($facing, 1), $facing);
		} else {
			// Restoring the last quarter of the base ejects entities away from it.
			$self->sweep($body->trim($opposite, 0.75), $facing);
		}
		foreach ($moves as ['to' => $to, 'block' => $block]) {
			$self->moving[self::key($to)] = true;
			foreach ($block->getCollisionBoxes() as $box) {
				$width = match (Facing::axis($direction)) {
					Axis::X => $box->getXLength(),
					Axis::Y => $box->getYLength(),
					Axis::Z => $box->getZLength(),
				};
				$front = $box->trimmedCopy(Facing::opposite($direction), $width)->extend($direction, 1);
				$self->sweep($front, $direction, $extending && $block instanceof Slime);
				// Bedrock carries riders on the top surface of ordinary blocks too.
				if (Facing::axis($direction) !== Axis::Y) {
					$top = $box->trimmedCopy(Facing::DOWN, $box->getYLength())->extend(Facing::UP, 0.0001);
					$self->sweep($top, $direction, carry: true);
				}
			}
		}
		return $self;
	}

	private static function key(Vector3 $position) : int
	{
		return World::blockHash($position->getFloorX(), $position->getFloorY(), $position->getFloorZ());
	}

	private function sweep(AxisAlignedBB $area, int $face, bool $launch = false, bool $carry = false) : void
	{
		foreach ($this->world->getNearbyEntities($area) as $entity) {
			if ($entity instanceof Painting || !$entity->isAlive() || $entity->isFlaggedForDespawn()
				|| ($entity instanceof Player && $entity->isSpectator())) {
				continue;
			}
			$box = $entity->getBoundingBox();
			if ($carry && (abs($box->minY - $area->minY) > 0.0001 || $entity->getMotion()->y > 0)) {
				continue;
			}
			$distance = $carry ? 1.0 : min(1.0, match ($face) {
				Facing::WEST => $box->maxX - $area->minX,
				Facing::EAST => $area->maxX - $box->minX,
				Facing::DOWN => $box->maxY - $area->minY,
				Facing::UP => $area->maxY - $box->minY,
				Facing::NORTH => $box->maxZ - $area->minZ,
				Facing::SOUTH => $area->maxZ - $box->minZ,
			});
			$id = spl_object_id($entity);
			$previous = $this->contacts[$id] ?? null;
			if ($previous !== null) {
				// A restored base takes precedence over a sticky pull into that base.
				if ($previous[2] !== $face) {
					continue;
				}
				$distance = max($distance, $previous[3]);
			}
			$this->contacts[$id] = [$entity, clone $box, $face, $distance, $launch || ($previous[4] ?? false)];
		}
	}

	/** Clip against stationary terrain. The new piston plate can be ahead of a small entity. */
	private function clip(AxisAlignedBB $box, int $face, float $distance) : float
	{
		$path = $box->extendedCopy($face, $distance);
		$offset = Facing::isPositive($face) ? $distance : -$distance;
		$axis = Facing::axis($face);
		$movingBoxes = [];
		foreach ($this->world->getCollisionBlocks($path) as $block) {
			if (isset($this->moving[self::key($block->getPosition())])) {
				foreach ($block->getCollisionBoxes() as $shape) {
					$movingBoxes[] = $shape;
				}
				continue;
			}
			foreach ($block->getCollisionBoxes() as $solid) {
				$offset = self::limitOffset($axis, $solid, $box, $offset);
			}
		}
		// If a wall prevents a full stroke, small objects can fit behind the plate.
		// Never move an entity through the wall or reverse its direction to escape.
		if (abs($offset) < $distance) {
			$end = $box->offsetTowardsCopy($face, abs($offset));
			$safe = $offset;
			foreach ($movingBoxes as $shape) {
				if ($shape->intersectsWith($end)) {
					$safe = self::limitOffset($axis, $shape, $box, $safe);
				}
			}
			if ($safe !== $offset) {
				$gap = $box->offsetTowardsCopy($face, abs($safe));
				foreach ($movingBoxes as $shape) {
					if ($shape->intersectsWith($gap)) {
						$safe = $offset;
						break;
					}
				}
				$offset = $safe;
			}
		}
		// An unloaded cell is never empty space, even with the piston in a loaded chunk.
		$limitX = (int) floor($path->maxX - 0.00001) >> 4;
		$limitZ = (int) floor($path->maxZ - 0.00001) >> 4;
		for ($x = (int) floor($path->minX) >> 4; $x <= $limitX; ++$x) {
			for ($z = (int) floor($path->minZ) >> 4; $z <= $limitZ; ++$z) {
				if (!$this->world->isChunkLoaded($x, $z) || $this->world->isChunkLocked($x, $z)) {
					return 0.0;
				}
			}
		}
		return abs($offset);
	}

	private static function limitOffset(int $axis, AxisAlignedBB $solid, AxisAlignedBB $box, float $offset) : float
	{
		return match ($axis) {
			Axis::X => $solid->calculateXOffset($box, $offset),
			Axis::Y => $solid->calculateYOffset($box, $offset),
			Axis::Z => $solid->calculateZOffset($box, $offset),
		};
	}

	/** Run only after the entire block transaction has committed. */
	public function apply() : void
	{
		foreach ($this->contacts as [$entity, $before, $face, $distance, $launch]) {
			if ($entity->isClosed() || !$entity->isAlive() || $entity->isFlaggedForDespawn()
				|| $entity->getWorld() !== $this->world || $entity->getBoundingBox() != $before) {
				continue;
			}
			$step = $this->clip($before, $face, $distance);
			if ($step <= 0.0) {
				continue;
			}
			[$x, $y, $z] = Facing::OFFSET[$face];
			$target = $entity->getPosition()->add($x * $step, $y * $step, $z * $step);
			if (!$this->world->isInWorld($target->getFloorX(), $target->getFloorY(), $target->getFloorZ())
				|| !self::relocate($entity, $target)) {
				continue;
			}
			// syncMovement serializes onGround immediately, before the next entity tick.
			$feet = clone $entity->getBoundingBox();
			$feet->maxY = $feet->minY - 0.00001;
			$feet->minY -= 0.001;
			$entity->onGround = $this->world->getCollisionBlocks($feet, true) !== [];
			$entity->setForceMovementUpdate();
			$entity->scheduleUpdate();
			if ($entity instanceof Player) {
				$entity->getNetworkSession()->syncMovement($target, mode: MovePlayerPacket::MODE_RESET);
			}
			if ($launch && $step >= $distance) {
				$entity->setMotion($entity->getMotion()->withComponents($x ?: null, $y ?: null, $z ?: null));
			}
		}
	}

	private static function relocate(Entity $entity, Vector3 $target) : bool
	{
		// PM 5 teleport() closes player windows, zeroes velocity and clears fall
		// distance. Invoke the engine's same-world position setter instead.
		static $setPosition = null;
		$setPosition ??= Closure::bind(
			static fn(Entity $entity, Vector3 $position) : bool => $entity->setPosition($position),
			null, Entity::class
		);
		return $setPosition($entity, $target);
	}
}
