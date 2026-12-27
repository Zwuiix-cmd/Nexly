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

use Nexly\Blocks\BlockMapping;
use Nexly\Blocks\Components\BlockComponentIds;
use Nexly\Events\Impl\RedstoneUpdateEvent;
use Nexly\Mappings\BlockMappings;
use pocketmine\block\Block;
use pocketmine\block\utils\RedstoneSignalEmitter;
use pocketmine\math\Vector3;
use pocketmine\world\format\Chunk;
use pocketmine\world\World;
use WeakMap;
use function max;
use function min;

/**
 * @internal Source outputs are state data. Received power belongs to a world position.
 */
final class BlockPowerTracker
{
	/** @var array<int, true> */
	private array $indexed = [];
	/** @var array<int, array{?int, ?int, int}> State ID => consumer threshold, strong face, output. */
	private array $states = [];
	/** @var WeakMap<World, array<int, array<int, array{int, ?int}>>> Chunk and cell => state ID and received level. */
	private WeakMap $history;

	public function __construct()
	{
		$this->history = new WeakMap();
	}

	/** @return list<int> State IDs that need a neighbour update on load. */
	public function index(BlockMapping $mapping, Block $block) : array
	{
		$type = $block->getTypeId();
		if (isset($this->indexed[$type])) {
			return [];
		}
		$root = $mapping->getEntry()->getStates()->getRoot();
		$components = $root->getCompoundTag("components");
		// Native emitters already notify their supports using live state (or tile data).
		$native = $block instanceof RedstoneSignalEmitter;
		if ($components?->getTag(BlockComponentIds::REDSTONE_CONSUMER) === null) {
			if ($native) {
				return [];
			}
			$producer = $components?->getTag(BlockComponentIds::REDSTONE_PRODUCER);
			if ($producer === null) {
				foreach ($root->getListTag("permutations") ?? [] as $permutation) {
					$producer = $permutation->getCompoundTag("components")?->getTag(BlockComponentIds::REDSTONE_PRODUCER);
					if ($producer !== null) {
						break;
					}
				}
			}
			if ($producer === null) {
				return [];
			}
		}

		$this->indexed[$type] = true;
		$ids = [];
		foreach ($block->generateStatePermutations() as $state) {
			$threshold = RedstoneComponents::consumer($state)?->getInt("min_power", 0);
			$face = $native ? null : RedstoneComponents::strongFace($state);
			$output = $face === null ? 0 : RedstoneComponents::output($state, $face);
			// A weak or zero-level producer still affects dust geometry across chunk borders.
			if ($threshold !== null || (!$native && BlockMappings::getInstance()->getStateComponent($state, BlockComponentIds::REDSTONE_PRODUCER) !== null)) {
				$id = $state->getStateId();
				$this->states[$id] = [$threshold, $output > 0 ? $face : null, $output];
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * A neighbour update for an unloaded chunk gets dropped by PocketMine.
	 * Recheck only tracked cells in reach of this chunk, including a possible
	 * intervening conductor. Enqueue positions without loading any blocks.
	 */
	public function refreshBoundary(World $world, int $chunkX, int $chunkZ, bool $unloading = false) : void
	{
		if (!isset($this->history[$world])) {
			return;
		}
		$chunks = &$this->history[$world];
		$x0 = $chunkX << Chunk::COORD_BIT_SIZE;
		$z0 = $chunkZ << Chunk::COORD_BIT_SIZE;
		$x1 = $x0 + Chunk::COORD_MASK;
		$z1 = $z0 + Chunk::COORD_MASK;
		for ($cx = $chunkX - 1; $cx <= $chunkX + 1; ++$cx) {
			for ($cz = $chunkZ - 1; $cz <= $chunkZ + 1; ++$cz) {
				$inside = $cx === $chunkX && $cz === $chunkZ;
				if ($inside && !$unloading) {
					continue;
				}
				foreach ($chunks[World::chunkHash($cx, $cz)] ?? [] as $key => [$id]) {
					World::getBlockXYZ($key, $x, $y, $z);
					$distance = $inside ? 1 + min($x - $x0, $z - $z0, $x1 - $x, $z1 - $z)
						: max(0, $x0 - $x, $x - $x1) + max(0, $z0 - $z, $z - $z1);
					if ($distance > 2) {
						continue;
					}
					$pos = new Vector3($x, $y, $z);
					$world->notifyNeighbourBlockUpdate($pos);
					$face = $this->states[$id][1];
					if ($face !== null) {
						$world->notifyNeighbourBlockUpdate($pos->getSide($face));
					}
				}
			}
		}
		if ($unloading) {
			unset($chunks[World::chunkHash($chunkX, $chunkZ)]);
		}
	}

	public function update(Block $block) : void
	{
		if ($this->states === []) {
			return;
		}
		$pos = $block->getPosition();
		$world = $pos->getWorld();
		$chunk = World::chunkHash($pos->getFloorX() >> Chunk::COORD_BIT_SIZE, $pos->getFloorZ() >> Chunk::COORD_BIT_SIZE);
		if (!isset($this->indexed[$block->getTypeId()]) && !isset($this->history[$world][$chunk])) {
			return;
		}
		$id = $block->getStateId();
		$key = World::blockHash($pos->getFloorX(), $pos->getFloorY(), $pos->getFloorZ());
		[$previous, $lastLevel] = $this->history[$world][$chunk][$key] ?? [null, null];
		if ($previous === null && !isset($this->states[$id])) {
			return;
		}
		[$threshold, $face, $output] = $this->states[$id] ?? [null, null, 0];
		[, $oldFace, $oldOutput] = $previous === null ? [null, null, 0] : $this->states[$previous];
		$level = $threshold === null ? null : Power::input($block);
		if ($previous === $id && $level === $lastLevel) {
			return;
		}

		// Commit before callbacks and notifications, which can revisit this cell.
		$this->history[$world] ??= [];
		$chunks = &$this->history[$world];
		if (isset($this->states[$id])) {
			$chunks[$chunk][$key] = [$id, $level];
		} else {
			unset($chunks[$chunk][$key]);
			if ($chunks[$chunk] === []) {
				unset($chunks[$chunk]);
			}
		}
		if ($oldFace !== null && $oldFace !== $face) {
			$world->notifyNeighbourBlockUpdate($pos->getSide($oldFace));
		}
		if ($face !== null && ($oldFace !== $face || $oldOutput !== $output)) {
			$world->notifyNeighbourBlockUpdate($pos->getSide($face));
		}
		if ($threshold !== null && $level >= $threshold) {
			(new RedstoneUpdateEvent($block, $level))->trigger();
		}
	}
}
