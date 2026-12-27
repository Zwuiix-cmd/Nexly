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

use Nexly\Blocks\Components\Types\MovementType;
use pocketmine\block\Block;
use pocketmine\block\tile\Chest;
use pocketmine\block\tile\Container;
use pocketmine\block\tile\Hopper;
use pocketmine\block\tile\Tile;
use pocketmine\data\bedrock\block\BlockStateSerializeException;
use pocketmine\data\bedrock\item\ItemTypeSerializeException;
use pocketmine\math\Vector3;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\world\BlockTransaction;
use pocketmine\world\World;

/**
 * @internal Transfer the container index and the blocks as one piston stroke.
 */
final class PistonContainers
{
	/** @var array<int, array{Tile&Container, Vector3, CompoundTag}> */
	private array $sources = [];
	/** @var array<int, Tile&Container> */
	private array $replacements = [];
	/** @var list<array{Chest, Chest}> */
	private array $pairs = [];

	public function __construct(private World $world) {}

	private static function key(Vector3 $at) : int
	{
		return World::blockHash($at->getFloorX(), $at->getFloorY(), $at->getFloorZ());
	}

	private static function snapshot(Tile $tile) : ?CompoundTag
	{
		try {
			return $tile->saveNBT();
		} catch (ItemTypeSerializeException|BlockStateSerializeException) {
			// A plugin may have inserted an item for which no disk codec exists.
			return null;
		}
	}

	/** Do not load a missing neighbour, or let getInventory() repair a broken pair while planning. */
	private static function partner(Chest $chest) : ?Chest
	{
		$pos = $chest->getPosition();
		$world = $pos->getWorld();
		$data = self::snapshot($chest);
		if ($data === null) {
			return null;
		}
		$x = $data->getInt(Chest::TAG_PAIRX);
		$z = $data->getInt(Chest::TAG_PAIRZ);
		if (!$world->isChunkLoaded($x >> 4, $z >> 4) || $world->isChunkLocked($x >> 4, $z >> 4)) {
			return null;
		}
		$peer = $world->getTileAt($x, $pos->getFloorY(), $z);
		if (!$peer instanceof Chest || $peer::class !== Chest::class || $peer->isClosed() || !$peer->isPaired()) {
			return null;
		}
		$other = self::snapshot($peer);
		return $other !== null && $other->getInt(Chest::TAG_PAIRX) === $pos->getFloorX() && $other->getInt(Chest::TAG_PAIRZ) === $pos->getFloorZ()
			&& $peer->getBlock()->hasSameTypeId($chest->getBlock()) ? $peer : null;
	}

	public static function movable(Block $block) : (Tile&Container)|null
	{
		$pos = $block->getPosition();
		if (!$pos->isValid() || !MovementType::supportsContainer($block)) {
			return null;
		}
		$world = $pos->getWorld();
		if (!$world->isChunkLoaded($pos->getFloorX() >> 4, $pos->getFloorZ() >> 4)
			|| $world->isChunkLocked($pos->getFloorX() >> 4, $pos->getFloorZ() >> 4)) {
			return null;
		}
		$tile = $world->getTile($pos);
		if (!$tile instanceof Container || $tile::class !== $block->getIdInfo()->getTileClass()
			|| $tile->isClosed() || !$tile->getPosition()->equals($pos) || $tile->getRealInventory()->getViewers() !== []) {
			return null;
		}
		if ($tile instanceof Chest && $tile->isPaired()) {
			$peer = self::partner($tile);
			if ($peer === null || $peer->getRealInventory()->getViewers() !== [] || $tile->getInventory()->getViewers() !== []) {
				return null;
			}
		}
		return $tile;
	}

	public function queue(Vector3 $from, Vector3 $to, Block $block) : bool
	{
		$source = self::movable($block);
		$key = self::key($from);
		if ($source === null || !$source->getPosition()->equals($from) || isset($this->sources[$key])) {
			return false;
		}
		$data = self::snapshot($source);
		if ($data === null) {
			return false;
		}
		$this->sources[$key] = [$source, $to->asVector3(), $data];
		return true;
	}

	public function ownsSource(Block $block) : bool
	{
		$entry = $this->sources[self::key($block->getPosition())] ?? null;
		return $entry !== null && self::movable($block) === $entry[0] && self::snapshot($entry[0])?->equals($entry[2]);
	}

	/** Verify a complete save/load cycle before detaching anything from the world. */
	public function prepare(BlockTransaction $transaction) : bool
	{
		foreach ($this->sources as $key => [$source, $to, $data]) {
			$dest = self::key($to);
			if (isset($this->replacements[$dest]) || $transaction->fetchBlock($to)->getIdInfo()->getTileClass() !== $source::class) {
				return false;
			}
			$nbt = (clone $data)->setInt(Tile::TAG_X, $to->getFloorX())->setInt(Tile::TAG_Y, $to->getFloorY())->setInt(Tile::TAG_Z, $to->getFloorZ());
			if ($source instanceof Chest && $source->isPaired()) {
				$peer = self::partner($source);
				if ($peer === null) {
					return false;
				}
				$other = self::key($peer->getPosition());
				// Bedrock separates a large chest when pushed, even when both halves move.
				$nbt->removeTag(Chest::TAG_PAIRX, Chest::TAG_PAIRZ);
				if (!isset($this->sources[$other]) || $key < $other) {
					$this->pairs[] = [$source, $peer];
				}
			}
			// Furnace and brewing inventory listeners capture the constructor position.
			$class = $source::class;
			$next = new $class($this->world, $to);
			try {
				$next->readSaveData($nbt);
				if (!self::snapshot($next)?->equals($nbt)) {
					return false;
				}
				foreach ($source->getRealInventory()->getContents() as $slot => $stack) {
					if (!$next->getRealInventory()->getItem($slot)->equalsExact($stack)) {
						return false;
					}
				}
			} finally {
				// Tile::__destruct() otherwise removes the live tile at this address on abort.
				$next->getPosition()->world = null;
			}
			$this->replacements[$dest] = $next;
		}
		return true;
	}

	/** @param array<int, Block> $before */
	public function commit(BlockTransaction $transaction, array $before) : bool
	{
		// All source and destination cells must belong to this transaction, including
		// neighbours with identical states which BlockTransaction would normally skip.
		foreach ($this->sources as $key => [$source, $to]) {
			if (!isset($before[$key], $before[self::key($to)]) || !$this->ownsSource($before[$key])) {
				return false;
			}
		}
		foreach ($transaction->getBlocks() as [$x, $y, $z, $block]) {
			$dest = $this->replacements[World::blockHash($x, $y, $z)] ?? null;
			if ($block->getIdInfo()->getTileClass() !== ($dest === null ? null : $dest::class)) {
				return false;
			}
		}
		// A stationary half also needs a block actor update with the pair tags removed.
		foreach ($this->pairs as [, $peer]) {
			$key = self::key($peer->getPosition());
			if (!isset($before[$key])) {
				$before[$key] = $peer->getBlock();
				$transaction->addBlock($peer->getPosition(), $before[$key]);
			}
		}

		// World::setBlockAt() invokes ChunkListener synchronously. A listener must
		// never see a partially moved inventory or trigger an external drop before
		// rollback. Hold notifications only for the chunks in this stroke.
		$listeners = [];
		try {
			foreach ($before as $block) {
				$pos = $block->getPosition();
				$x = $pos->getFloorX() >> 4;
				$z = $pos->getFloorZ() >> 4;
				$key = World::chunkHash($x, $z);
				if (!isset($listeners[$key])) {
					$listeners[$key] = $this->world->getChunkListeners($x, $z);
					foreach ($listeners[$key] as $listener) {
						$this->world->unregisterChunkListener($listener, $x, $z);
					}
				}
			}
			$this->write($transaction, $before);
		} finally {
			foreach ($listeners as $key => $group) {
				World::getXZ($key, $x, $z);
				foreach ($group as $listener) {
					$this->world->registerChunkListener($listener, $x, $z);
				}
			}
		}

		// Changes by an observer belong to the next operation. Never roll them
		// back into a second copy of the original contents.
		foreach ($before as $block) {
			$pos = $block->getPosition()->asVector3();
			foreach ($this->world->getChunkListeners($pos->getFloorX() >> 4, $pos->getFloorZ() >> 4) as $listener) {
				$listener->onBlockChanged($pos);
			}
		}
		return true;
	}

	/** @param array<int, Block> $before */
	private function write(BlockTransaction $transaction, array $before) : void
	{
		$applied = false;
		try {
			foreach ($this->pairs as [$chest]) {
				$chest->unpair();
			}
			// Remove all old indices before publishing any destination. Calling
			// onBlockDestroyed() here would drop the same items a second time.
			foreach ($this->sources as [$source]) {
				$this->detach($source);
			}
			// Block writes can call third-party implementations. Publish the contents
			// only when all final block states and their empty tiles are in place.
			foreach ($transaction->getBlocks() as [$x, $y, $z, $block]) {
				$this->world->setBlockAt($x, $y, $z, $block);
			}
			foreach ($this->replacements as $next) {
				$temp = $this->world->getTile($next->getPosition());
				if (!$temp instanceof Container || $temp::class !== $next::class || $temp->getRealInventory()->getContents() !== []) {
					throw new \RuntimeException("Container destination changed during block placement.");
				}
				$temp->close();
				$next->getPosition()->world = $this->world;
				$this->world->addTile($next);
			}
			$applied = true;
		} finally {
			if (!$applied) {
				foreach ($this->replacements as $next) {
					if ($next->getPosition()->isValid()) {
						$this->detach($next);
					}
				}
				foreach ($this->sources as [$source]) {
					if (!$source->getPosition()->isValid()) {
						$this->world->getTile($source->getPosition())?->close();
						$source->getPosition()->world = $this->world;
						$this->world->addTile($source);
					}
				}
				foreach ($this->pairs as [$chest, $peer]) {
					$chest->pairWith($peer);
				}
				foreach ($before as $block) {
					$this->world->setBlock($block->getPosition(), $block);
				}
			}
		}
		foreach ($this->sources as [$source, $to]) {
			$target = $this->replacements[self::key($to)];
			if ($source instanceof Hopper && $target instanceof Hopper) {
				NexlyHopper::inheritTiming($source, $target);
			}
			$source->close();
		}
	}

	private function detach(Tile $tile) : void
	{
		$p = $tile->getPosition();
		$chunk = $this->world->getChunk($p->getFloorX() >> 4, $p->getFloorZ() >> 4);
		if ($chunk !== null && $this->world->getTile($p) === $tile) {
			$chunk->removeTile($tile);
		}
		$p->world = null;
	}
}
