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

use Nexly\Blocks\Components\BlockComponentIds;
use Nexly\Blocks\Components\Types\Face;
use Nexly\Mappings\BlockMappings;
use pocketmine\block\Block;
use pocketmine\block\Slab;
use pocketmine\block\utils\SlabType;
use pocketmine\math\Axis;
use pocketmine\math\Facing;
use pocketmine\nbt\tag\CompoundTag;
use function array_search;

/**
 * Reads the same resolved state as the palette sent to the client.
 */
final class RedstoneComponents
{
	private static function component(Block $block, string $key) : ?CompoundTag
	{
		$component = BlockMappings::getInstance()->getStateComponent($block, $key);
		return $component instanceof CompoundTag ? $component : null;
	}

	public static function consumer(Block $block) : ?CompoundTag
	{
		return self::component($block, BlockComponentIds::REDSTONE_CONSUMER);
	}

	/** Wire cutting is independent of whether a consumer relays power. */
	public static function blocksWire(Block $block) : bool
	{
		$config = self::component($block, BlockComponentIds::REDSTONE_CONDUCTIVITY);
		if ($config !== null) {
			return (bool) $config->getByte("redstoneConductor", 0);
		}
		if ($block instanceof Slab) {
			return $block->getSlabType() === SlabType::DOUBLE;
		}
		return !BlockMappings::getInstance()->isCustom($block) && !$block->isTransparent() && $block->isFullCube();
	}

	public static function conducts(Block $block) : bool
	{
		return self::blocksWire($block) && (bool) (self::consumer($block)?->getByte("propagates_power", 0) ?? 1);
	}

	public static function allowsStepDown(Block $block) : bool
	{
		// Conductors always carry dust down their sides. For insulators
		// the step flag only controls high-to-low propagation.
		if (self::blocksWire($block)) {
			return true;
		}
		$config = self::component($block, BlockComponentIds::REDSTONE_CONDUCTIVITY);
		return $config === null ? !$block instanceof Slab : (bool) $config->getByte("allowsWireToStepDown", 1);
	}

	private static function worldFace(Block $block, CompoundTag $producer, string $name) : ?int
	{
		$face = array_search($name, Face::ALL, true);
		if ($face === false) {
			return null;
		}
		if ($producer->getByte("transform_relative", 0) !== 0) {
			$transform = self::component($block, BlockComponentIds::TRANSFORMATION);
			if ($transform !== null) {
				// Bedrock stores signed quarter turns. Positive angles use the
				// opposite convention to PocketMine's clockwise face rotation.
				foreach (["RX" => Axis::X, "RY" => Axis::Y, "RZ" => Axis::Z] as $key => $axis) {
					if (Facing::axis($face) !== $axis) {
						for ($turns = $transform->getInt($key, 0) & 3; $turns > 0; --$turns) {
							$face = Facing::rotate($face, $axis, false);
						}
					}
				}
			}
		}
		return $face;
	}

	private static function connected(Block $block, CompoundTag $producer, int $towards) : bool
	{
		$faces = $producer->getListTag("connected_faces");
		if ($faces === null) {
			return true;
		}
		foreach ($faces as $face) {
			if (self::worldFace($block, $producer, $face->getValue()) === $towards) {
				return true;
			}
		}
		return false;
	}

	public static function connects(Block $block, int $towards) : bool
	{
		$producer = self::component($block, BlockComponentIds::REDSTONE_PRODUCER);
		return $producer !== null && self::connected($block, $producer, $towards);
	}

	public static function strongFace(Block $block) : ?int
	{
		$producer = self::component($block, BlockComponentIds::REDSTONE_PRODUCER);
		if ($producer === null) {
			return null;
		}
		$face = self::worldFace($block, $producer, $producer->getString("strongly_powered_face", ""));
		return $face !== null && self::connected($block, $producer, $face) ? $face : null;
	}

	public static function output(Block $block, int $towards) : int
	{
		$producer = self::component($block, BlockComponentIds::REDSTONE_PRODUCER);
		return $producer !== null && self::connected($block, $producer, $towards) ? $producer->getInt("power", 0) : 0;
	}
}
