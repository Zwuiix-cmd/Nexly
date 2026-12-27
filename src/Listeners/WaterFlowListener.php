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

namespace Nexly\Listeners;

use Nexly\Blocks\Vanilla\WaterFlow;
use Nexly\Blocks\Vanilla\Waterloggable;
use pocketmine\block\Water;
use pocketmine\event\block\BlockUpdateEvent;
use pocketmine\event\Listener;
use pocketmine\event\world\ChunkLoadEvent;
use pocketmine\event\world\WorldUnloadEvent;
use pocketmine\math\AxisAlignedBB;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\scheduler\ClosureTask;
use pocketmine\scheduler\TaskScheduler;
use pocketmine\world\World;

final class WaterFlowListener implements Listener
{
	/** @var array<string, int> World, position and primary type for the next fluid tick. */
	private array $pending = [];

	/** @var array<int, array<int, array<int, true>>> Deferred positions by world and missing chunk. */
	private array $deferred = [];

	public function __construct(private TaskScheduler $scheduler) {}

	public function onWorldUnload(WorldUnloadEvent $event) : void
	{
		unset($this->deferred[$event->getWorld()->getId()]);
	}

	public function onChunkLoad(ChunkLoadEvent $event) : void
	{
		$world = $event->getWorld();
		$id = $world->getId();
		$chunk = World::chunkHash($event->getChunkX(), $event->getChunkZ());
		$cells = $this->deferred[$id][$chunk] ?? [];
		unset($this->deferred[$id][$chunk]);
		foreach ($cells as $key => $_) {
			World::getBlockXYZ($key, $x, $y, $z);
			if ($world->isChunkLoaded($x >> 4, $z >> 4)) {
				$world->notifyNeighbourBlockUpdate(new Vector3($x, $y, $z));
			} else {
				$this->deferred[$id][World::chunkHash($x >> 4, $z >> 4)][$key] = true;
			}
		}
	}

	/** @priority HIGHEST */
	public function onUpdate(BlockUpdateEvent $event) : void
	{
		$block = $event->getBlock();
		if (!$block instanceof Water && !$block instanceof Waterloggable) {
			return;
		}
		$water = WaterFlow::at($block);
		if ($water === null) {
			return;
		}

		$pos = $block->getPosition();
		$world = $pos->getWorld();
		if ($block instanceof Water) {
			if (!WaterFlow::touchesLayer($block)) {
				return;
			}
			// A normal Liquid tick sees only primary blocks and would drain this stream.
			// Preserve the entity notification usually made by World after BlockUpdateEvent.
			$event->cancel();
			foreach ($world->getNearbyEntities(AxisAlignedBB::one()->offset($pos->x, $pos->y, $pos->z)) as $entity) {
				$entity->onNearbyBlockChange();
			}
		}

		// Primary campfires and doors must keep their own update slots.
		$key = $world->getId() . ':' . World::blockHash($pos->getFloorX(), $pos->getFloorY(), $pos->getFloorZ());
		$type = $block->getTypeId();
		if (($this->pending[$key] ?? null) === $type) {
			return;
		}
		$this->pending[$key] = $type;
		$this->scheduler->scheduleDelayedTask(new ClosureTask(function () use ($world, $key, $pos, $type) : void {
			if (($this->pending[$key] ?? null) !== $type) {
				return;
			}
			unset($this->pending[$key]);
			if (!$world->isLoaded()) {
				return;
			}
			$x = $pos->getFloorX();
			$z = $pos->getFloorZ();
			$hash = World::blockHash($x, $pos->getFloorY(), $z);
			if (!$world->isInLoadedTerrain($pos)) {
				$this->deferred[$world->getId()][World::chunkHash($x >> 4, $z >> 4)][$hash] = true;
				return;
			}
			$current = $world->getBlock($pos);
			if ($current->getTypeId() !== $type || ($liquid = WaterFlow::at($current)) === null) {
				return;
			}
			// A missing neighbour is unknown, not an empty cell. Do not drain its stream.
			foreach (Facing::HORIZONTAL as $face) {
				[$dx, , $dz] = Facing::OFFSET[$face];
				$cx = ($x + $dx) >> 4;
				$cz = ($z + $dz) >> 4;
				if (($cx !== ($x >> 4) || $cz !== ($z >> 4)) && !$world->isChunkLoaded($cx, $cz)) {
					$this->deferred[$world->getId()][World::chunkHash($cx, $cz)][$hash] = true;
					if (!$liquid->isSource()) {
						return;
					}
				}
			}
			WaterFlow::tick($current);
		}), $water->tickRate());
	}
}
