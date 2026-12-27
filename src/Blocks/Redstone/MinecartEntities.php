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

use pocketmine\block\DetectorRail;
use pocketmine\entity\Entity;
use pocketmine\inventory\Inventory;
use pocketmine\inventory\InventoryHolder;
use pocketmine\math\AxisAlignedBB;
use pocketmine\network\mcpe\protocol\types\entity\EntityIds;
use WeakMap;

final class MinecartEntities
{
	/** @var WeakMap<Entity, int>|null */
	private static ?WeakMap $lastRailTick = null;

	public static function isMinecart(Entity $entity) : bool
	{
		// Plugins can supply server-side entities for these vanilla IDs.
		return !$entity->isClosed() && $entity->isAlive() && !$entity->isFlaggedForDespawn() && match ($entity::getNetworkTypeId()) {
			EntityIds::MINECART, EntityIds::CHEST_MINECART, EntityIds::HOPPER_MINECART,
			EntityIds::TNT_MINECART, EntityIds::COMMAND_BLOCK_MINECART => true,
			default => false,
		};
	}

	/** @param Entity[] $entities */
	public static function first(array $entities, bool $storageOnly = false, ?AxisAlignedBB $bounds = null) : ?Entity
	{
		$selected = null;
		foreach ($entities as $entity) {
			if (!self::isMinecart($entity) || ($storageOnly && !self::hasStorage($entity))
				|| ($bounds !== null && !$bounds->intersectsWith($entity->getBoundingBox()))) {
				continue;
			}
			// Chunk iteration order changes when an entity moves. Runtime ID is
			// the stable creation order available to PocketMine during this load.
			if ($selected === null || $entity->getId() < $selected->getId()) {
				$selected = $entity;
			}
		}
		return $selected;
	}

	private static function hasStorage(Entity $entity) : bool
	{
		return $entity instanceof InventoryHolder && match ($entity::getNetworkTypeId()) {
			EntityIds::CHEST_MINECART, EntityIds::HOPPER_MINECART => true,
			default => false,
		};
	}

	public static function storage(?Entity $cart) : ?Inventory
	{
		return $cart instanceof InventoryHolder && self::hasStorage($cart) ? $cart->getInventory() : null;
	}

	public static function onDetector(DetectorRail $rail) : ?Entity
	{
		$pos = $rail->getPosition();
		$bounds = (new AxisAlignedBB(0.2, 0, 0.2, 0.8, 0.8, 0.8))->offset($pos->x, $pos->y, $pos->z);
		return self::first($pos->getWorld()->getNearbyEntities($bounds));
	}

	/** @internal */
	public static function claimRailTick(Entity $entity, int $tick) : bool
	{
		$updates = self::$lastRailTick ??= new WeakMap();
		if (($updates[$entity] ?? null) === $tick) {
			return false;
		}
		$updates[$entity] = $tick;
		return true;
	}
}
