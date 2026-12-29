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

namespace Nexly\Items;

use pocketmine\block\Air;
use pocketmine\block\BaseSign;
use pocketmine\block\Carpet;
use pocketmine\block\Planks;
use pocketmine\block\Slab;
use pocketmine\block\Wood;
use pocketmine\block\Wool;
use pocketmine\item\Armor;
use pocketmine\item\Axe;
use pocketmine\item\Food;
use pocketmine\item\Hoe;
use pocketmine\item\Item;
use pocketmine\item\Pickaxe;
use pocketmine\item\Shovel;
use pocketmine\item\Sword;
use pocketmine\item\TieredTool;
use pocketmine\item\ToolTier;
use function array_unique;
use function array_values;
use function explode;
use function file_get_contents;
use function in_array;
use function json_decode;
use function preg_match;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
use function strpos;
use function substr;
use const JSON_THROW_ON_ERROR;

/**
 * Infers tags from supported PocketMine item/block types and identifiers.
 */
final class ItemTagResolver
{
	/** @var array<string, string[]>|null */
	private static ?array $vanillaTagsByItemId = null;

	/** @return array<string, string[]> */
	private static function getVanillaTagsByItemId() : array
	{
		if (self::$vanillaTagsByItemId !== null) {
			return self::$vanillaTagsByItemId;
		}

		$groups = json_decode(file_get_contents(__DIR__ . "/item_tags.json"), true, flags: JSON_THROW_ON_ERROR);
		$tagsByItemId = [];
		foreach ($groups as $tag => $itemIds) {
			foreach ($itemIds as $itemId) {
				$tagsByItemId[$itemId][] = $tag;
			}
		}
		return self::$vanillaTagsByItemId = $tagsByItemId;
	}

	/** @return string[] */
	public static function forItem(Item $item, string $stringId) : array
	{
		$identifier = str_contains($stringId, ":") ? $stringId : "minecraft:" . $stringId;
		$vanillaTagsByItemId = self::getVanillaTagsByItemId();
		if (isset($vanillaTagsByItemId[$identifier])) {
			return $vanillaTagsByItemId[$identifier];
		}

		$separator = strpos($stringId, ":");
		$path = $separator === false ? $stringId : substr($stringId, $separator + 1);
		$tags = self::inferToolTags($item, $path);
		self::inferArmorTags($item, $path, $tags);
		self::inferFoodTags($item, $path, $tags);
		self::inferIdentifierTags($path, $tags);
		self::inferBlockTags($item, $path, $tags);

		return array_values(array_unique($tags));
	}

	/** @return string[] */
	private static function inferToolTags(Item $item, string $path) : array
	{
		$tags = [];
		$isDigger = $item instanceof Axe || $item instanceof Hoe || $item instanceof Pickaxe || $item instanceof Shovel;
		$isTool = $isDigger || $item instanceof Sword;
		if ($isTool) {
			self::add($tags, ItemTag::IS_TOOL);
		}
		if ($isDigger) {
			self::add($tags, ItemTag::DIGGER);
		}
		$typeTag = match (true) {
			$item instanceof Axe => ItemTag::IS_AXE,
			$item instanceof Hoe => ItemTag::IS_HOE,
			$item instanceof Pickaxe => ItemTag::IS_PICKAXE,
			$item instanceof Shovel => ItemTag::IS_SHOVEL,
			$item instanceof Sword => ItemTag::IS_SWORD,
			default => null,
		};
		if ($typeTag !== null) {
			self::add($tags, $typeTag);
		}

		if ($item instanceof TieredTool) {
			$tier = match ($item->getTier()) {
				ToolTier::WOOD => ItemTag::WOODEN_TIER,
				ToolTier::STONE => ItemTag::STONE_TIER,
				ToolTier::COPPER => ItemTag::COPPER_TIER,
				ToolTier::IRON => ItemTag::IRON_TIER,
				ToolTier::GOLD => ItemTag::GOLDEN_TIER,
				ToolTier::DIAMOND => ItemTag::DIAMOND_TIER,
				ToolTier::NETHERITE => ItemTag::NETHERITE_TIER,
				default => null,
			};
			if ($tier !== null) {
				self::add($tags, $tier);
			}
		} elseif ($isTool || str_ends_with($path, "_spear")) {
			$prefix = explode("_", $path, 2)[0];
			$tier = match ($prefix) {
				"wooden" => ItemTag::WOODEN_TIER,
				"stone" => ItemTag::STONE_TIER,
				"copper" => ItemTag::COPPER_TIER,
				"iron" => ItemTag::IRON_TIER,
				"golden" => ItemTag::GOLDEN_TIER,
				"diamond" => ItemTag::DIAMOND_TIER,
				"netherite" => ItemTag::NETHERITE_TIER,
				default => null,
			};
			if ($tier !== null) {
				self::add($tags, $tier);
			}
		}
		if (str_ends_with($path, "_spear")) {
			self::add($tags, ItemTag::IS_SPEAR);
		}
		if ($path === "mace") {
			self::add($tags, ItemTag::IS_SWORD);
			self::add($tags, ItemTag::IS_TOOL);
		}
		return $tags;
	}

	/** @param string[] $tags */
	private static function inferArmorTags(Item $item, string $path, array &$tags) : void
	{
		if ($item instanceof Armor) {
			$wearableSuffixes = ["_helmet", "_chestplate", "_leggings", "_boots"];
			foreach ($wearableSuffixes as $suffix) {
				if (str_ends_with($path, $suffix)) {
					self::add($tags, ItemTag::IS_ARMOR);
					self::add($tags, ItemTag::TRIMMABLE_ARMORS);
					self::addArmorTier($path, $tags);
					break;
				}
			}
		}
	}

	/** @param string[] $tags */
	private static function addArmorTier(string $path, array &$tags) : void
	{
		$tiers = [
			"chainmail" => ItemTag::CHAINMAIL_TIER,
			"copper" => ItemTag::COPPER_TIER,
			"diamond" => ItemTag::DIAMOND_TIER,
			"golden" => ItemTag::GOLDEN_TIER,
			"iron" => ItemTag::IRON_TIER,
			"leather" => ItemTag::LEATHER_TIER,
			"netherite" => ItemTag::NETHERITE_TIER,
		];
		foreach ($tiers as $prefix => $tier) {
			if (str_starts_with($path, $prefix . "_")) {
				self::add($tags, $tier);
				return;
			}
		}
	}

	/** @param string[] $tags */
	private static function inferFoodTags(Item $item, string $path, array &$tags) : void
	{
		if ($item instanceof Food) {
			self::add($tags, ItemTag::IS_FOOD);
		}
		if (in_array($path, [
			"beef", "chicken", "cooked_beef", "cooked_chicken", "cooked_mutton", "cooked_porkchop",
			"cooked_rabbit", "mutton", "porkchop", "rabbit", "rabbit_stew", "rotten_flesh"
		], true)) {
			self::add($tags, ItemTag::IS_MEAT);
		}
		if (str_starts_with($path, "cooked_") || $path === "rabbit_stew") {
			self::add($tags, ItemTag::IS_COOKED);
		}
		if (in_array($path, ["cod", "cooked_cod", "cooked_salmon", "pufferfish", "salmon", "tropical_fish"], true)) {
			self::add($tags, ItemTag::IS_FISH);
		}
	}

	/** @param string[] $tags */
	private static function inferIdentifierTags(string $path, array &$tags) : void
	{
		self::addWhen($tags, $path === "arrow", ItemTag::ARROW);
		self::addWhen($tags, str_ends_with($path, "_banner"), ItemTag::BANNER);
		self::addWhen($tags, str_ends_with($path, "_spawn_egg"), ItemTag::SPAWN_EGG);
		self::addWhen($tags, str_starts_with($path, "music_disc_"), ItemTag::MUSIC_DISC);
		self::addWhen($tags, $path === "minecart" || str_ends_with($path, "_minecart"), ItemTag::IS_MINECART);
		self::addWhen($tags, str_ends_with($path, "_boat") || str_ends_with($path, "_raft"), ItemTag::BOAT);
		self::addWhen($tags, str_ends_with($path, "_boat") || str_ends_with($path, "_raft"), ItemTag::BOATS);
		self::addWhen($tags, str_ends_with($path, "_door"), ItemTag::DOOR);
		self::addWhen($tags, str_ends_with($path, "_sign") || str_ends_with($path, "_hanging_sign"), ItemTag::SIGN);
		self::addWhen($tags, str_ends_with($path, "_hanging_sign"), ItemTag::HANGING_SIGN);
		self::addWhen($tags, $path === "painting", ItemTag::HANGING_ACTOR);
		self::addWhen($tags, str_ends_with($path, "_pottery_sherd"), ItemTag::DECORATED_POT_SHERDS);
		self::addWhen($tags, in_array($path, ["writable_book", "written_book"], true), ItemTag::LECTERN_BOOKS);
		self::addWhen($tags, in_array($path, ["book", "enchanted_book", "writable_book", "written_book"], true), ItemTag::BOOKSHELF_BOOKS);
		self::addWhen($tags, str_contains($path, "horse_armor"), ItemTag::HORSE_ARMOR);
		self::addWhen($tags, str_contains($path, "nautilus_armor"), ItemTag::NAUTILUS_ARMOR);
		self::addWhen($tags, str_ends_with($path, "_harness"), ItemTag::HARNESS);
		self::addWhen($tags, $path === "trident", ItemTag::IS_TRIDENT);
		self::addWhen($tags, $path === "shears", ItemTag::IS_SHEARS);
		self::addWhen($tags, in_array($path, ["ice_crystal", "icicle"], true), ItemTag::IS_PICKAXE_ITEM_DESTRUCTIBLE);
		self::addWhen($tags, in_array($path, ["charcoal", "coal"], true), ItemTag::COALS);
		self::addWhen($tags, in_array($path, ["blue_egg", "brown_egg", "egg"], true), ItemTag::EGG);
		self::addWhen($tags, in_array($path, ["copper_nugget", "gold_nugget", "iron_nugget"], true), ItemTag::METAL_NUGGETS);
		self::addWhen($tags, in_array($path, ["red_sand", "sand"], true), ItemTag::SAND);
		self::addWhen($tags, in_array($path, ["soul_sand", "soul_soil"], true), ItemTag::SOUL_FIRE_BASE_BLOCKS);
		self::addWhen($tags, in_array($path, ["brown_mushroom", "red_mushroom", "shelf_mushroom"], true), ItemTag::MUSHROOMS_FOR_STEW);
		self::addWhen($tags, str_ends_with($path, "_armor_trim_smithing_template"), ItemTag::TRIM_TEMPLATES);
		self::addWhen($tags, $path === "netherite_upgrade_smithing_template", ItemTag::TRANSFORM_TEMPLATES);
		self::addWhen($tags, $path === "netherite_ingot", ItemTag::TRANSFORM_MATERIALS);
		self::addWhen(
			$tags,
			in_array($path, [
				"amethyst_shard", "copper_ingot", "diamond", "emerald", "gold_ingot", "iron_ingot",
				"lapis_lazuli", "netherite_ingot", "quartz", "redstone", "resin_brick"
			], true),
			ItemTag::TRIM_MATERIALS
		);
		self::addWhen(
			$tags,
			in_array($path, [
				"diamond_axe", "diamond_boots", "diamond_chestplate", "diamond_helmet", "diamond_hoe",
				"diamond_horse_armor", "diamond_leggings", "diamond_nautilus_armor", "diamond_pickaxe",
				"diamond_shovel", "diamond_spear", "diamond_sword", "golden_boots"
			], true),
			ItemTag::TRANSFORMABLE_ITEMS
		);
		self::addWhen($tags, in_array($path, ["blackstone", "cobbled_deepslate", "cobblestone"], true), ItemTag::STONE_CRAFTING_MATERIALS);
		self::addWhen($tags, in_array($path, ["blackstone", "cobbled_deepslate", "cobblestone"], true), ItemTag::STONE_TOOL_MATERIALS);
		self::addWhen($tags, in_array($path, ["chiseled_stone_bricks", "cracked_stone_bricks", "mossy_stone_bricks", "stone_bricks"], true), ItemTag::STONE_BRICKS);
	}

	/** @param string[] $tags */
	private static function inferBlockTags(Item $item, string $path, array &$tags) : void
	{
		$block = $item->getBlock();
		if ($block instanceof Air) {
			return;
		}

		if ($block instanceof Wood) {
			self::add($tags, ItemTag::LOGS);
			self::addWhen($tags, !str_starts_with($path, "crimson_") && !str_starts_with($path, "warped_"), ItemTag::LOGS_THAT_BURN);
			self::addWhen($tags, str_starts_with($path, "mangrove_"), ItemTag::MANGROVE_LOGS);
			self::addWhen($tags, str_starts_with($path, "crimson_"), ItemTag::CRIMSON_STEMS);
			self::addWhen($tags, str_starts_with($path, "warped_"), ItemTag::WARPED_STEMS);
		}
		self::addWhen($tags, $block instanceof Planks, ItemTag::PLANKS);
		self::addWhen($tags, $block instanceof Wool, ItemTag::WOOL);
		self::addWhen($tags, $block instanceof BaseSign, ItemTag::SIGN);
		self::addWhen(
			$tags,
			$block instanceof Wool || $block instanceof Carpet || str_ends_with($path, "_wool_slab") || str_ends_with($path, "_wool_stairs"),
			ItemTag::VIBRATION_DAMPER
		);
		self::addWhen(
			$tags,
			$block instanceof Slab && preg_match('/^(acacia|bamboo|birch|cherry|dark_oak|jungle|mangrove|oak|pale_oak|poplar|spruce)_slab$/', $path) === 1,
			ItemTag::WOODEN_SLABS
		);
	}

	/** @param string[] $tags */
	private static function add(array &$tags, ItemTag $tag) : void
	{
		$tags[] = $tag->value;
	}

	/** @param string[] $tags */
	private static function addWhen(array &$tags, bool $condition, ItemTag $tag) : void
	{
		if ($condition) {
			self::add($tags, $tag);
		}
	}
}
