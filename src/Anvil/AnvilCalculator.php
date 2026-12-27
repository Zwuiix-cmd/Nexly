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

namespace Nexly\Anvil;

use InvalidArgumentException;
use pocketmine\data\bedrock\item\ItemTypeNames;
use pocketmine\data\bedrock\item\ItemTypeSerializeException;
use pocketmine\data\bedrock\ItemTagToIdMap;
use pocketmine\item\Book;
use pocketmine\item\Durable;
use pocketmine\item\EnchantedBook;
use pocketmine\item\enchantment\AvailableEnchantmentRegistry;
use pocketmine\item\enchantment\EnchantmentInstance;
use pocketmine\item\enchantment\ItemEnchantmentTagRegistry;
use pocketmine\item\enchantment\ItemEnchantmentTags;
use pocketmine\item\enchantment\Rarity;
use pocketmine\item\Item;
use pocketmine\item\Trident;
use pocketmine\item\VanillaItems;
use pocketmine\nbt\tag\IntTag;
use pocketmine\world\format\io\GlobalItemDataHandlers;
use function array_merge;
use function intdiv;
use function max;
use function mb_check_encoding;
use function min;

final class AnvilCalculator
{
	private const TOO_EXPENSIVE = 40;
	private const MAX_REPAIR_COST = 2147483647;
	private const REPAIR_COST_TAG = "RepairCost";

	private const MATERIAL_BY_ITEM = [
		ItemTypeNames::ELYTRA => ItemTypeNames::PHANTOM_MEMBRANE,
		ItemTypeNames::MACE => ItemTypeNames::BREEZE_ROD,
		ItemTypeNames::TURTLE_HELMET => ItemTypeNames::TURTLE_SCUTE,
		ItemTypeNames::WOLF_ARMOR => ItemTypeNames::ARMADILLO_SCUTE,
	];
	private const MATERIAL_BY_TIER = [
		"minecraft:chainmail_tier" => ItemTypeNames::IRON_INGOT,
		"minecraft:copper_tier" => ItemTypeNames::COPPER_INGOT,
		"minecraft:diamond_tier" => ItemTypeNames::DIAMOND,
		"minecraft:golden_tier" => ItemTypeNames::GOLD_INGOT,
		"minecraft:iron_tier" => ItemTypeNames::IRON_INGOT,
		"minecraft:leather_tier" => ItemTypeNames::LEATHER,
		"minecraft:netherite_tier" => ItemTypeNames::NETHERITE_INGOT,
	];

	public static function calculate(Item $input, Item $material, ?string $name = null, bool $creative = false) : ?AnvilResult
	{
		if ($input->isNull() || ($name !== null && !mb_check_encoding($name, "UTF-8"))) {
			return null;
		}

		$output = clone $input;
		$material = clone $material;
		$hasMaterial = !$material->isNull();
		try {
			$inputPenalty = self::getPenalty($output);
			$materialPenalty = $hasMaterial ? self::getPenalty($material) : 0;
		} catch (InvalidArgumentException) {
			return null;
		}

		$materialCount = 0;
		$work = 0;
		if ($hasMaterial) {
			$fromBook = $material instanceof EnchantedBook && $material->hasEnchantments();
			// PocketMine counts the breaking use in its maximum; Bedrock's repair formula excludes it.
			$maxDamage = $output instanceof Durable ? $output->getMaxDurability() - 1 : 0;
			$quarter = intdiv($maxDamage, 4);
			if ($output instanceof Durable && $quarter > 0 && self::repairsWith($output, $material)) {
				$damage = $output->getDamage();
				$materialCount = min($material->getCount(), intdiv($damage + $quarter - 1, $quarter));
				$work = $materialCount;
				$output->setDamage(max(0, $damage - $materialCount * $quarter));
			} else {
				$materialCount = $output->getCount();
				if ($materialCount > $material->getCount()) {
					return null;
				}

				if (!$fromBook) {
					if (!$output instanceof Durable || !$material instanceof Durable || $maxDamage <= 0 ||
						$output->getTypeId() !== $material->getTypeId() || $output->getMaxDurability() !== $material->getMaxDurability()) {
						return null;
					}
					$remaining = max(0, $maxDamage - $output->getDamage()) + max(0, $maxDamage - $material->getDamage());
					$damage = max(0, $maxDamage - $remaining - intdiv($maxDamage * 12, 100));
					if ($damage < $output->getDamage()) {
						$output->setDamage($damage);
						$work = 2;
					}
				}

				$enchantmentWork = self::mergeEnchantments($output, $material, $fromBook);
				if ($enchantmentWork > 0 && $output instanceof Book) {
					$enchantedBook = VanillaItems::ENCHANTED_BOOK();
					if ($output->getCount() > $enchantedBook->getMaxStackSize()) {
						return null;
					}
					$enchantedBook->setNamedTag($output->getNamedTag());
					$output = $enchantedBook;
				}
				$work += $enchantmentWork;
			}

			if ($work === 0) {
				return null;
			}
		}

		$rename = $name !== null && ($name === "" ? $input->hasCustomName() : $name !== $input->getName());
		if ($work === 0 && !$rename) {
			return null;
		}

		$levels = min(self::MAX_REPAIR_COST, $inputPenalty + $materialPenalty + $work + (int) $rename);
		if ($work === 0) {
			$levels = min(self::TOO_EXPENSIVE - 1, $levels);
		}
		if ($levels >= self::TOO_EXPENSIVE && !$creative) {
			return null;
		}

		if ($rename) {
			$output->setCustomName($name);
			$output->getNamedTag()->getCompoundTag("display")?->removeTag("FilteredName");
		}
		if ($work > 0) {
			$penalty = min(self::MAX_REPAIR_COST, 2 * max($inputPenalty, $materialPenalty) + 1);
			$output->getNamedTag()->setInt(self::REPAIR_COST_TAG, $penalty);
		}

		return new AnvilResult($output, $levels, $materialCount);
	}

	private static function getPenalty(Item $item) : int
	{
		$tag = $item->getNamedTag()->getTag(self::REPAIR_COST_TAG);
		return $tag instanceof IntTag ? max(0, $tag->getValue()) : 0;
	}

	private static function repairsWith(Item $input, Item $material) : bool
	{
		$serializer = GlobalItemDataHandlers::getSerializer();
		try {
			$inputId = $serializer->serializeType($input)->getName();
			$materialId = $serializer->serializeType($material)->getName();
		} catch (ItemTypeSerializeException) {
			return false;
		}

		if (isset(self::MATERIAL_BY_ITEM[$inputId])) {
			return $materialId === self::MATERIAL_BY_ITEM[$inputId];
		}

		$tags = ItemTagToIdMap::getInstance();
		if ($inputId === ItemTypeNames::SHIELD || $tags->tagContainsId("minecraft:wooden_tier", $inputId)) {
			return $tags->tagContainsId("minecraft:planks", $materialId);
		}
		if ($tags->tagContainsId("minecraft:stone_tier", $inputId)) {
			return $tags->tagContainsId("minecraft:stone_tool_materials", $materialId);
		}
		foreach (self::MATERIAL_BY_TIER as $tier => $ingredient) {
			if ($materialId === $ingredient && $tags->tagContainsId($tier, $inputId)) {
				return true;
			}
		}

		return false;
	}

	private static function mergeEnchantments(Item $output, Item $material, bool $fromBook) : int
	{
		$registry = AvailableEnchantmentRegistry::getInstance();
		$isBook = $output instanceof Book || $output instanceof EnchantedBook;
		// Axolotl knows the trident enchantment tag but omits it from the vanilla item.
		$tridentWithoutTags = $output instanceof Trident && $output->getEnchantmentTags() === [];
		$work = 0;
		foreach ($material->getEnchantments() as $instance) {
			$type = $instance->getType();
			$incoming = $instance->getLevel();
			if ($incoming <= 0 || !$registry->isRegistered($type)) {
				continue;
			}
			if (!$isBook && !$registry->isAvailableForItem($type, $output)) {
				$tags = array_merge($registry->getPrimaryItemTags($type), $registry->getSecondaryItemTags($type));
				if (!$tridentWithoutTags || !ItemEnchantmentTagRegistry::getInstance()->isTagArrayIntersection($tags, [ItemEnchantmentTags::TRIDENT])) {
					continue;
				}
			}
			$current = $output->getEnchantmentLevel($type);
			$level = min($type->getMaxLevel(), $incoming === $current ? $current + 1 : max($incoming, $current));
			if ($level <= $current) {
				continue;
			}

			if ($current === 0) {
				foreach ($output->getEnchantments() as $existing) {
					if (!$type->isCompatibleWith($existing->getType())) {
						continue 2;
					}
				}
			}

			$multiplier = match ($type->getRarity()) {
				Rarity::COMMON => 1,
				Rarity::UNCOMMON => 2,
				Rarity::RARE => 4,
				Rarity::MYTHIC => 8,
				default => null,
			};
			if ($multiplier === null) {
				continue;
			}
			if ($fromBook) {
				$multiplier = max(1, intdiv($multiplier, 2));
			}

			$output->addEnchantment(new EnchantmentInstance($type, $level));
			$work += ($level - $current) * $multiplier;
		}

		return $work > 0 && $output->getCount() > 1 ? self::TOO_EXPENSIVE : $work;
	}
}
