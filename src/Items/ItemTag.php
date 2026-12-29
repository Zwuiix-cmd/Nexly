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

/**
 * Vanilla Bedrock item tags, based on Axolotl BedrockData item_tags.json.
 */
enum ItemTag : string
{
	case ARROW = "minecraft:arrow";
	case BANNER = "minecraft:banner";
	case BOAT = "minecraft:boat";
	case BOATS = "minecraft:boats";
	case BOOKSHELF_BOOKS = "minecraft:bookshelf_books";
	case CHAINMAIL_TIER = "minecraft:chainmail_tier";
	case COALS = "minecraft:coals";
	case COPPER_TIER = "minecraft:copper_tier";
	case CRIMSON_STEMS = "minecraft:crimson_stems";
	case DECORATED_POT_SHERDS = "minecraft:decorated_pot_sherds";
	case DIAMOND_TIER = "minecraft:diamond_tier";
	case DIGGER = "minecraft:digger";
	case DOOR = "minecraft:door";
	case EGG = "minecraft:egg";
	case GOLDEN_TIER = "minecraft:golden_tier";
	case HANGING_ACTOR = "minecraft:hanging_actor";
	case HANGING_SIGN = "minecraft:hanging_sign";
	case HARNESS = "minecraft:harness";
	case HORSE_ARMOR = "minecraft:horse_armor";
	case IRON_TIER = "minecraft:iron_tier";
	case IS_ARMOR = "minecraft:is_armor";
	case IS_AXE = "minecraft:is_axe";
	case IS_COOKED = "minecraft:is_cooked";
	case IS_FISH = "minecraft:is_fish";
	case IS_FOOD = "minecraft:is_food";
	case IS_HOE = "minecraft:is_hoe";
	case IS_MEAT = "minecraft:is_meat";
	case IS_MINECART = "minecraft:is_minecart";
	case IS_PICKAXE = "minecraft:is_pickaxe";
	case IS_PICKAXE_ITEM_DESTRUCTIBLE = "minecraft:is_pickaxe_item_destructible";
	case IS_SHEARS = "minecraft:is_shears";
	case IS_SHOVEL = "minecraft:is_shovel";
	case IS_SPEAR = "minecraft:is_spear";
	case IS_SWORD = "minecraft:is_sword";
	case IS_TOOL = "minecraft:is_tool";
	case IS_TRIDENT = "minecraft:is_trident";
	case LEATHER_TIER = "minecraft:leather_tier";
	case LECTERN_BOOKS = "minecraft:lectern_books";
	case LOGS = "minecraft:logs";
	case LOGS_THAT_BURN = "minecraft:logs_that_burn";
	case MANGROVE_LOGS = "minecraft:mangrove_logs";
	case METAL_NUGGETS = "minecraft:metal_nuggets";
	case MUSHROOMS_FOR_STEW = "minecraft:mushrooms_for_stew";
	case MUSIC_DISC = "minecraft:music_disc";
	case NAUTILUS_ARMOR = "minecraft:nautilus_armor";
	case NETHERITE_TIER = "minecraft:netherite_tier";
	case PLANKS = "minecraft:planks";
	case SAND = "minecraft:sand";
	case SIGN = "minecraft:sign";
	case SOUL_FIRE_BASE_BLOCKS = "minecraft:soul_fire_base_blocks";
	case SPAWN_EGG = "minecraft:spawn_egg";
	case STONE_BRICKS = "minecraft:stone_bricks";
	case STONE_CRAFTING_MATERIALS = "minecraft:stone_crafting_materials";
	case STONE_TIER = "minecraft:stone_tier";
	case STONE_TOOL_MATERIALS = "minecraft:stone_tool_materials";
	case SULFUR_CUBE_ARCHETYPE_BOUNCY = "minecraft:sulfur_cube_archetype_bouncy";
	case SULFUR_CUBE_ARCHETYPE_COLD = "minecraft:sulfur_cube_archetype_cold";
	case SULFUR_CUBE_ARCHETYPE_EXPLOSIVE = "minecraft:sulfur_cube_archetype_explosive";
	case SULFUR_CUBE_ARCHETYPE_FAST_FLAT = "minecraft:sulfur_cube_archetype_fast_flat";
	case SULFUR_CUBE_ARCHETYPE_FAST_SLIDING = "minecraft:sulfur_cube_archetype_fast_sliding";
	case SULFUR_CUBE_ARCHETYPE_HIGH_RESISTANCE = "minecraft:sulfur_cube_archetype_high_resistance";
	case SULFUR_CUBE_ARCHETYPE_HOT = "minecraft:sulfur_cube_archetype_hot";
	case SULFUR_CUBE_ARCHETYPE_LIGHT = "minecraft:sulfur_cube_archetype_light";
	case SULFUR_CUBE_ARCHETYPE_REGULAR = "minecraft:sulfur_cube_archetype_regular";
	case SULFUR_CUBE_ARCHETYPE_SLOW_BOUNCY = "minecraft:sulfur_cube_archetype_slow_bouncy";
	case SULFUR_CUBE_ARCHETYPE_SLOW_FLAT = "minecraft:sulfur_cube_archetype_slow_flat";
	case SULFUR_CUBE_ARCHETYPE_SLOW_SLIDING = "minecraft:sulfur_cube_archetype_slow_sliding";
	case SULFUR_CUBE_ARCHETYPE_STICKY = "minecraft:sulfur_cube_archetype_sticky";
	case TRANSFORM_MATERIALS = "minecraft:transform_materials";
	case TRANSFORM_TEMPLATES = "minecraft:transform_templates";
	case TRANSFORMABLE_ITEMS = "minecraft:transformable_items";
	case TRIM_MATERIALS = "minecraft:trim_materials";
	case TRIM_TEMPLATES = "minecraft:trim_templates";
	case TRIMMABLE_ARMORS = "minecraft:trimmable_armors";
	case VIBRATION_DAMPER = "minecraft:vibration_damper";
	case WARPED_STEMS = "minecraft:warped_stems";
	case WOODEN_SLABS = "minecraft:wooden_slabs";
	case WOODEN_TIER = "minecraft:wooden_tier";
	case WOOL = "minecraft:wool";

	public function getName() : string
	{
		return $this->name;
	}

	public function getValue() : string
	{
		return $this->value;
	}
}
