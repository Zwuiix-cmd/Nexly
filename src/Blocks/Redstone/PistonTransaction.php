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

use Nexly\Blocks\Vanilla\WaterLayer;
use pocketmine\block\Block;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\math\Vector3;
use pocketmine\world\BlockTransaction;
use pocketmine\world\format\Chunk;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use pocketmine\world\World;

/**
 * @internal
 */
final class PistonTransaction
{
	/** @var array<string, int> */
	private array $expected = [];
	private BlockTransaction $transaction;
	private ?PistonContainers $containers = null;
	private bool $refused = false;

	public function __construct(private World $world)
	{
		$this->transaction = new BlockTransaction($world);
	}

	public function read(Vector3 $position) : ?Block
	{
		$x = $position->getFloorX();
		$y = $position->getFloorY();
		$z = $position->getFloorZ();
		$block = $this->readLive($x, $y, $z);
		if ($block !== null) {
			$this->expected["$x:$y:$z"] ??= $block->getStateId();
		}
		return $block;
	}

	private function readLive(int $x, int $y, int $z) : ?Block
	{
		$chunkX = $x >> Chunk::COORD_BIT_SIZE;
		$chunkZ = $z >> Chunk::COORD_BIT_SIZE;
		if (!$this->world->isInWorld($x, $y, $z) || !$this->world->isChunkLoaded($chunkX, $chunkZ)
			|| $this->world->isChunkLocked($chunkX, $chunkZ)) {
			return null;
		}
		$block = $this->world->getBlockAt($x, $y, $z, false, false);
		/* The block transaction cannot move or restore the liquid layer alongside the primary state. */
		if (WaterLayer::get($block->getPosition()) !== null
			|| ($block->getIdInfo()->getTileClass() === null && $this->world->getTileAt($x, $y, $z) !== null)) {
			return null;
		}
		return $block;
	}

	public function replace(Vector3 $position, Block $block) : void
	{
		$this->transaction->addBlock($position, $block);
	}

	public function move(Vector3 $from, Vector3 $to, Block $block) : void
	{
		if ($block->getIdInfo()->getTileClass() !== null) {
			$this->containers ??= new PistonContainers($this->world);
			if (!$this->containers->queue($from, $to, $block)) {
				$this->refused = true;
			}
		}
		$this->replace($to, $block);
	}

	public function apply() : bool
	{
		if ($this->refused) {
			return false;
		}
		$registry = RuntimeBlockStateRegistry::getInstance();
		$serializer = GlobalBlockStateHandlers::getSerializer();
		$before = [];
		foreach ($this->transaction->getBlocks() as [$x, $y, $z, $block]) {
			$live = $this->readLive($x, $y, $z);
			if ($live === null || $live->getStateId() !== ($this->expected["$x:$y:$z"] ?? null)
				|| !$registry->hasStateId($block->getStateId()) || !$serializer->isRegistered($block)) {
				return false;
			}
			if ($live->getIdInfo()->getTileClass() !== null && !$this->containers?->ownsSource($live)) {
				return false;
			}
			if ($this->containers !== null) {
				$before[World::blockHash($x, $y, $z)] = $live;
			} elseif ($block->getIdInfo()->getTileClass() !== null) {
				return false;
			}
		}
		if ($this->containers === null) {
			return $this->transaction->apply();
		}
		return $this->containers->prepare($this->transaction) && $this->containers->commit($this->transaction, $before);
	}
}
