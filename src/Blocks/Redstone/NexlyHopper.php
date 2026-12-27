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
use pocketmine\block\Hopper;
use pocketmine\block\tile\Barrel;
use pocketmine\block\tile\BrewingStand;
use pocketmine\block\tile\Chest;
use pocketmine\block\tile\Container;
use pocketmine\block\tile\Furnace;
use pocketmine\block\tile\Hopper as HopperTile;
use pocketmine\block\tile\ShulkerBox;
use pocketmine\block\tile\Tile;
use pocketmine\entity\object\ItemEntity;
use pocketmine\math\AxisAlignedBB;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\world\World;
use WeakMap;
use function max;
use function min;

final class NexlyHopper extends Hopper
{
	private const INTERVAL = 8;

	/** @var WeakMap<HopperTile, int>|null */
	private static ?WeakMap $lastTick = null;
	/** @var WeakMap<HopperTile, int>|null */
	private static ?WeakMap $nextCollection = null;
	/** @var WeakMap<HopperTile, int>|null */
	private static ?WeakMap $received = null;

	/**
	 * PocketMine 5 persists TransferCooldown but exposes no accessor. A full NBT
	 * round trip would also overwrite the live inventory, name and lock.
	 */
	private static function cooldown(HopperTile $tile, ?int $value = null) : int
	{
		static $access = null;
		$access ??= Closure::bind(static function (HopperTile $tile, ?int $value) : int {
			if ($value !== null) {
				$tile->transferCooldown = $value;
			}
			return $tile->transferCooldown;
		}, null, HopperTile::class);
		return $access($tile, $value);
	}

	/** @internal The piston has already restored TransferCooldown from NBT. */
	public static function inheritTiming(HopperTile $source, HopperTile $target) : void
	{
		foreach ([self::$lastTick, self::$received, self::$nextCollection] as $timing) {
			if (isset($timing[$source])) {
				$timing[$target] = $timing[$source];
			}
		}
	}

	private static function available(World $world, Vector3 $at) : bool
	{
		$x = $at->getFloorX();
		$z = $at->getFloorZ();
		return $world->isInWorld($x, $at->getFloorY(), $z) && $world->isChunkLoaded($x >> 4, $z >> 4)
			&& !$world->isChunkLocked($x >> 4, $z >> 4);
	}

	private static function accessible(Tile $tile) : bool
	{
		if ($tile->isClosed()) {
			return false;
		}
		if ($tile instanceof Chest && $tile->isPaired()) {
			$pos = $tile->getPosition();
			$data = $tile->getSpawnCompound();
			$other = new Vector3($data->getInt(Chest::TAG_PAIRX), $pos->y, $data->getInt(Chest::TAG_PAIRZ));
			if (!self::available($pos->getWorld(), $other)) {
				return false;
			}
			$pair = $tile->getPair();
			if ($pair === null || $pair->isClosed() || !$pair->isPaired()) {
				return false;
			}
			$back = $pair->getSpawnCompound();
			return $back->getInt(Chest::TAG_PAIRX) === $pos->getFloorX() && $back->getInt(Chest::TAG_PAIRZ) === $pos->getFloorZ();
		}
		return $tile instanceof Chest || $tile instanceof Barrel || $tile instanceof ShulkerBox
			|| $tile instanceof HopperTile || $tile instanceof Furnace || $tile instanceof BrewingStand;
	}

	public function onScheduledUpdate() : void
	{
		$world = $this->position->getWorld();
		if (!self::available($world, $this->position)) {
			$world->scheduleDelayedBlockUpdate($this->position, 1);
			return;
		}
		$tile = $world->getTile($this->position);
		if (!$tile instanceof HopperTile || $tile->isClosed()) {
			return;
		}
		$world->scheduleDelayedBlockUpdate($this->position, 1);
		$tick = $world->getServer()->getTick();
		self::$lastTick ??= new WeakMap();
		if ((self::$lastTick[$tile] ?? null) === $tick) {
			return;
		}
		self::$lastTick[$tile] = $tick;

		$powered = Power::input($this) > 0;
		if ($this->isPowered() !== $powered) {
			$world->setBlock($this->position, (clone $this)->setPowered($powered));
			if ($tile->isClosed()) {
				return;
			}
		}
		$delay = self::cooldown($tile);
		// A receiving hopper may still be queued for this very tick.
		if ($delay > 0 && (self::$received[$tile] ?? null) !== $tick) {
			$delay = self::cooldown($tile, $delay - 1);
		}
		if ($powered) {
			return;
		}

		$moved = $delay <= 0 && $tile->getInventory()->getContents() !== [] && $this->push($world, $tile, $tick);
		if ($tile->isClosed()) {
			return;
		}
		$above = $this->position->up();
		if (self::available($world, $above) && self::hasRoom($tile)) {
			$source = $world->getTile($above);
			if ($source instanceof Container) {
				if ($delay <= 0 && self::accessible($source)) {
					$moved = HopperTransfer::move($source->getInventory(), $tile->getInventory(), Facing::DOWN) || $moved;
				}
			} elseif ($delay <= 0 || (self::$nextCollection[$tile] ?? 0) <= $tick) {
				$moved = $this->intake($world, $tile, $tick, $delay <= 0) || $moved;
			}
		}
		if ($moved && !$tile->isClosed()) {
			self::cooldown($tile, self::INTERVAL);
		}
	}

	private static function hasRoom(HopperTile $tile) : bool
	{
		$inv = $tile->getInventory();
		for ($i = 0; $i < $inv->getSize(); ++$i) {
			if ($inv->isSlotEmpty($i)) {
				return true;
			}
			$item = $inv->getItem($i);
			if ($item->getCount() < min($item->getMaxStackSize(), $inv->getMaxStackSize())) {
				return true;
			}
		}
		return false;
	}

	private function push(World $world, HopperTile $tile, int $tick) : bool
	{
		$at = $this->position->getSide($this->getFacing());
		if (!self::available($world, $at)) {
			return false;
		}
		$target = $world->getTile($at);
		if (!$target instanceof Container) {
			$bounds = AxisAlignedBB::one()->offset($at->x, $at->y, $at->z);
			$cart = MinecartEntities::first($world->getNearbyEntities($bounds), true);
			$storage = MinecartEntities::storage($cart);
			return $storage !== null && HopperTransfer::move($tile->getInventory(), $storage, $this->getFacing());
		}
		if (!self::accessible($target)) {
			return false;
		}
		$to = $target->getInventory();
		$empty = $target instanceof HopperTile && $to->getContents() === [];
		if (!HopperTransfer::move($tile->getInventory(), $to, $this->getFacing())) {
			return false;
		}
		if ($empty && !$target->isClosed()) {
			self::cooldown($target, max(self::INTERVAL, self::cooldown($target)));
			self::$received ??= new WeakMap();
			self::$received[$target] = $tick;
		}
		return true;
	}

	/** A cart above takes precedence over loose items, even if its inventory is empty. */
	private function intake(World $world, HopperTile $tile, int $tick, bool $canTransfer) : bool
	{
		$pos = $this->position;
		// Query the chunk entity index once. Carts intersect the cell above, while
		// drops may also sit inside the bowl and have a lower upper bound.
		$bounds = new AxisAlignedBB($pos->x, $pos->y + 10 / 16, $pos->z, $pos->x + 1, $pos->y + 2, $pos->z + 1);
		$entities = $world->getNearbyEntities($bounds);
		if ($entities === []) {
			return false;
		}
		$above = AxisAlignedBB::one()->offset($pos->x, $pos->y + 1, $pos->z);
		$cart = MinecartEntities::first($entities, true, $above);
		if ($cart !== null) {
			$storage = MinecartEntities::storage($cart);
			return $canTransfer && $storage !== null && HopperTransfer::move($storage, $tile->getInventory(), Facing::DOWN);
		}
		if ((self::$nextCollection[$tile] ?? 0) <= $tick) {
			$bounds->maxY = $pos->y + 1.75;
			foreach ($entities as $entity) {
				if ($entity instanceof ItemEntity && $bounds->intersectsWith($entity->getBoundingBox())
					&& HopperTransfer::collect($tile->getInventory(), $entity)) {
					self::$nextCollection ??= new WeakMap();
					self::$nextCollection[$tile] = $tick + self::INTERVAL;
					break;
				}
			}
		}
		return false;
	}
}
