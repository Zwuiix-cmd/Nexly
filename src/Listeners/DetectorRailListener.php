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

use Nexly\Blocks\BlockMapping;
use Nexly\Blocks\Redstone\BlockPowerTracker;
use Nexly\Blocks\Redstone\NexlyDetectorRail;
use Nexly\Blocks\Redstone\Power;
use Nexly\Blocks\Redstone\RedstoneTiming;
use pocketmine\block\Block;
use pocketmine\block\DetectorRail;
use pocketmine\block\PressurePlate;
use pocketmine\event\block\BlockUpdateEvent;
use pocketmine\event\Listener;
use pocketmine\event\world\ChunkLoadEvent;
use pocketmine\event\world\ChunkUnloadEvent;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\world\format\Chunk;
use pocketmine\world\format\PalettedBlockArray;
use pocketmine\world\format\SubChunk;
use pocketmine\world\World;

/**
 * One section palette scan for detector rails, pressure plates and custom circuits.
 */
final class DetectorRailListener implements Listener
{
	private BlockPowerTracker $components;
	private const SENSOR = 1;
	private const COMPONENT = 2;

	/** @var array<int, int> */
	private array $active = [];

	public function __construct(NexlyDetectorRail|PressurePlate ...$sensors)
	{
		$this->components = new BlockPowerTracker();
		foreach ($sensors as $sensor) {
			foreach ($sensor->generateStatePermutations() as $state) {
				if (Power::output($state, Facing::DOWN) > 0) {
					$this->active[$state->getStateId()] = self::SENSOR;
				}
			}
		}
	}

	public function watchComponents(BlockMapping $mapping, Block $block) : void
	{
		foreach ($this->components->index($mapping, $block) as $id) {
			$this->active[$id] = ($this->active[$id] ?? 0) | self::COMPONENT;
		}
	}

	public function isNeeded() : bool
	{
		return $this->active !== [];
	}

	/** @priority MONITOR */
	public function onChunkUnload(ChunkUnloadEvent $event) : void
	{
		$this->components->refreshBoundary($event->getWorld(), $event->getChunkX(), $event->getChunkZ(), unloading: true);
	}

	/** @priority MONITOR */
	public function onBlockUpdate(BlockUpdateEvent $event) : void
	{
		$block = $event->getBlock();
		$this->components->update($block);
		// Direct writes and explosions can bypass onBreak. PocketMine only wakes
		// neighbours of the replaced cell, not those beyond its powered support.
		$removed = RedstoneTiming::releaseSensor($block);
		if ($removed !== null) {
			if ($removed === DetectorRail::class) {
				NexlyDetectorRail::notifyRemoteComparators($block);
			}
			$below = $block->getPosition()->down();
			$block->getPosition()->getWorld()->notifyNeighbourBlockUpdate($below);
		}
	}

	public function onChunkLoad(ChunkLoadEvent $event) : void
	{
		$this->components->refreshBoundary($event->getWorld(), $event->getChunkX(), $event->getChunkZ());
		if ($event->isNewChunk()) {
			return;
		}
		$x0 = $event->getChunkX() << Chunk::COORD_BIT_SIZE;
		$z0 = $event->getChunkZ() << Chunk::COORD_BIT_SIZE;
		foreach ($event->getChunk()->getSubChunks() as $index => $section) {
			$primary = $section->getBlockLayers()[0] ?? null;
			if ($primary === null) {
				continue;
			}
			foreach ($primary->getPalette() as $state) {
				if (isset($this->active[$state])) {
					$this->wake($event->getWorld(), $primary, $x0, $index * SubChunk::EDGE_LENGTH, $z0);
					break;
				}
			}
		}
	}

	private function wake(World $world, PalettedBlockArray $layer, int $x0, int $y0, int $z0) : void
	{
		for ($x = 0; $x < SubChunk::EDGE_LENGTH; ++$x) {
			for ($z = 0; $z < SubChunk::EDGE_LENGTH; ++$z) {
				for ($y = 0; $y < SubChunk::EDGE_LENGTH; ++$y) {
					$flags = $this->active[$layer->get($x, $y, $z)] ?? 0;
					if ($flags !== 0) {
						$pos = new Vector3($x0 + $x, $y0 + $y, $z0 + $z);
						if (($flags & self::SENSOR) !== 0) {
							$world->scheduleDelayedBlockUpdate($pos, 1);
						}
						if (($flags & self::COMPONENT) !== 0) {
							$world->notifyNeighbourBlockUpdate($pos);
						}
					}
				}
			}
		}
	}
}
