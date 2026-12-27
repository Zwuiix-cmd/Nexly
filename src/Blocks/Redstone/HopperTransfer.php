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

use pocketmine\block\inventory\BrewingStandInventory;
use pocketmine\block\inventory\DoubleChestInventory;
use pocketmine\block\inventory\FurnaceInventory;
use pocketmine\block\inventory\HopperInventory;
use pocketmine\block\inventory\ShulkerBoxInventory;
use pocketmine\entity\object\ItemEntity;
use pocketmine\inventory\Inventory;
use pocketmine\inventory\SlotValidatedInventory;
use pocketmine\item\Item;
use pocketmine\item\ItemTypeIds;
use pocketmine\math\Facing;
use function in_array;
use function min;
use function spl_object_id;

/**
 * @phpstan-type Change array{Inventory, int, Item, Item}
 */
final class HopperTransfer
{
	/** Direction of travel. DOWN inserts from the top or extracts from the bottom. */
	public static function move(Inventory $from, Inventory $to, int $direction) : bool
	{
		if ($from === $to || ($direction !== Facing::DOWN && !in_array($direction, Facing::HORIZONTAL, true))) {
			return false;
		}
		foreach ($from->getContents() as $slot => $stack) {
			if ($from instanceof FurnaceInventory && ($direction !== Facing::DOWN || (
				$slot !== FurnaceInventory::SLOT_RESULT && ($slot !== FurnaceInventory::SLOT_FUEL || $stack->getTypeId() !== ItemTypeIds::BUCKET)
			))) {
				continue;
			}
			if ($from instanceof BrewingStandInventory && ($direction !== Facing::DOWN
				|| $slot < BrewingStandInventory::SLOT_BOTTLE_LEFT || $slot > BrewingStandInventory::SLOT_BOTTLE_RIGHT)) {
				continue;
			}

			$remainder = clone $stack;
			$one = $remainder->pop();
			$changes = self::insert($to, $one, $direction);
			if ($changes !== []) {
				$changes[] = [$from, $slot, $stack, $remainder];
				return self::commit($changes);
			}
		}
		return false;
	}

	public static function collect(HopperInventory $to, ItemEntity $entity) : bool
	{
		if ($entity->isClosed() || $entity->isFlaggedForDespawn() || !$entity->isAlive()) {
			return false;
		}
		$before = clone $entity->getItem();
		$remainder = clone $before;
		$changes = self::insert($to, $remainder, Facing::DOWN);
		if ($changes === [] || $entity->isClosed() || $entity->isFlaggedForDespawn() || !$entity->getItem()->equalsExact($before)) {
			return false;
		}
		return self::commit($changes, $entity, $remainder->getCount());
	}

	/** @return list<Change> Decrement the proposed stack only, until all affected slots are checked. */
	private static function insert(Inventory $to, Item $stack, int $direction) : array
	{
		$first = 0;
		$last = $to->getSize() - 1;
		$limit = min($stack->getMaxStackSize(), $to->getMaxStackSize());
		$type = $stack->getTypeId();
		if ($to instanceof FurnaceInventory) {
			if ($direction === Facing::DOWN) {
				$first = $last = FurnaceInventory::SLOT_INPUT;
			} else {
				if ($type === ItemTypeIds::BUCKET) {
					$limit = 1;
				} elseif ($stack->getFuelTime() <= 0) {
					return [];
				}
				$first = $last = FurnaceInventory::SLOT_FUEL;
			}
		} elseif ($to instanceof BrewingStandInventory) {
			if ($direction === Facing::DOWN) {
				if (!self::ingredient($to, $stack)) {
					return [];
				}
				$first = $last = BrewingStandInventory::SLOT_INGREDIENT;
			} elseif ($type === ItemTypeIds::BLAZE_POWDER) {
				$first = $last = BrewingStandInventory::SLOT_FUEL;
			} elseif (in_array($type, [ItemTypeIds::POTION, ItemTypeIds::SPLASH_POTION, ItemTypeIds::LINGERING_POTION, ItemTypeIds::GLASS_BOTTLE], true)) {
				$first = BrewingStandInventory::SLOT_BOTTLE_LEFT;
				$last = BrewingStandInventory::SLOT_BOTTLE_RIGHT;
				$limit = 1;
			} else {
				return [];
			}
		} elseif ($to instanceof ShulkerBoxInventory && !$to->canAddItem($stack)) {
			return [];
		}

		$changes = [];
		for ($slot = $first; $slot <= $last && !$stack->isNull(); ++$slot) {
			$before = $to->getItem($slot);
			if (!$before->isNull() && !$before->canStackWith($stack)) {
				continue;
			}
			$count = min($stack->getCount(), $limit - $before->getCount());
			if ($count <= 0) {
				continue;
			}
			$after = (clone $stack)->setCount($before->getCount() + $count);
			if (!self::accepts($to, $slot, $after)) {
				continue;
			}
			$changes[] = [$to, $slot, $before, $after];
			$stack->setCount($stack->getCount() - $count);
		}
		return $changes;
	}

	private static function ingredient(BrewingStandInventory $to, Item $stack) : bool
	{
		$holder = $to->getHolder();
		if (!$holder->isValid()) {
			return false;
		}
		$recipes = $holder->getWorld()->getServer()->getCraftingManager();
		foreach ([$recipes->getPotionTypeRecipes(), $recipes->getPotionContainerChangeRecipes()] as $list) {
			foreach ($list as $recipe) {
				if ($recipe->getIngredient()->accepts($stack)) {
					return true;
				}
			}
		}
		return false;
	}

	private static function accepts(Inventory $inventory, int $slot, Item $after) : bool
	{
		if ($inventory instanceof SlotValidatedInventory) {
			foreach ($inventory->getSlotValidators() as $validator) {
				if ($validator->validate($inventory, clone $after, $slot) !== null) {
					return false;
				}
			}
		}
		if ($inventory instanceof DoubleChestInventory) {
			[$half, $index] = self::half($inventory, $slot);
			return self::accepts($half, $index, $after);
		}
		return true;
	}

	/** @return array{Inventory, int} */
	private static function half(DoubleChestInventory $inventory, int $slot) : array
	{
		$left = $inventory->getLeftSide();
		return $slot < $left->getSize() ? [$left, $slot] : [$inventory->getRightSide(), $slot - $left->getSize()];
	}

	/**
	 * Preserve PocketMine's slot updates for viewers. Delay inventory listeners, including
	 * those on the physical chest half, until they can observe both ends of the transfer.
	 * @param list<Change> $changes
	 */
	private static function commit(array $changes, ?ItemEntity $entity = null, int $remaining = 0) : bool
	{
		$notify = [];
		$listeners = [];
		foreach ($changes as [$inv, $slot, $before]) {
			if (!$inv->getItem($slot)->equalsExact($before)) {
				return false;
			}
			$targets = [[$inv, $slot]];
			if ($inv instanceof DoubleChestInventory) {
				$targets[] = self::half($inv, $slot);
			}
			foreach ($targets as [$target, $index]) {
				$key = spl_object_id($target);
				if (isset($notify[$key][$index])) {
					return false;
				}
				$notify[$key][$index] = $before;
				$listeners[$key] ??= [$target, $target->getListeners()->toArray()];
			}
		}

		foreach ($listeners as [$target, $saved]) {
			$target->getListeners()->remove(...$saved);
		}
		$publicationError = null;
		try {
			foreach ($changes as [$inv, $slot, , $after]) {
				$inv->setItem($slot, $after);
			}
			if ($entity !== null) {
				if ($remaining > 0) {
					try {
						$entity->setStackSize($remaining);
					} catch (\Throwable $e) {
						// PM updates the count before broadcasting. Undoing just the
						// inventory after a packet hook failed would destroy items.
						if ($entity->getItem()->getCount() !== $remaining) {
							throw $e;
						}
						$publicationError = $e;
					}
				} else {
					// World saves check canSaveWithChunk(), even for flagged entities.
					$entity->setCanSaveWithChunk(false);
					$entity->flagForDespawn();
				}
			}
		} catch (\Throwable $e) {
			foreach ($changes as [$inv, $slot, $before]) {
				$inv->setItem($slot, $before);
			}
			throw $e;
		} finally {
			foreach ($listeners as [$target, $saved]) {
				$target->getListeners()->add(...$saved);
			}
		}
		foreach ($listeners as $key => [$target, $saved]) {
			foreach ($notify[$key] as $index => $before) {
				foreach ($saved as $listener) {
					$listener->onSlotChange($target, $index, $before);
				}
			}
		}
		if ($publicationError !== null) {
			throw $publicationError;
		}
		return true;
	}
}
