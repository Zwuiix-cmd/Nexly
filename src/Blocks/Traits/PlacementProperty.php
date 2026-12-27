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

namespace Nexly\Blocks\Traits;

use Nexly\Blocks\Components\Types\Face;
use Nexly\Blocks\Vanilla\NexlyCopperSlab;
use Nexly\Blocks\Vanilla\NexlySlab;
use Nexly\Blocks\Vanilla\NexlyWoodenSlab;
use pocketmine\block\Slab;
use pocketmine\block\Stair;
use pocketmine\block\Trapdoor;
use pocketmine\block\utils\SlabType;
use pocketmine\data\bedrock\block\BlockStateDeserializeException;
use pocketmine\data\bedrock\block\BlockStateNames as Names;
use pocketmine\data\bedrock\block\convert\BlockStateReader;
use pocketmine\data\bedrock\block\convert\BlockStateWriter;
use pocketmine\data\bedrock\block\convert\property\Property;
use function array_search;

/**
 * @implements Property<Stair|Trapdoor|Slab>
 */
final class PlacementProperty implements Property
{
	public const DOUBLE = "nexly:double";

	public function __construct(private string $name) {}

	public function getName() : string
	{
		return $this->name;
	}

	/** Read the same legacy world formats on the server and on chunk workers. */
	public static function read(BlockStateReader $in, string $name, bool $slab) : string|bool
	{
		if ($name === Names::MC_CARDINAL_DIRECTION) {
			try {
				$facing = $in->readCardinalHorizontalFacing();
			} catch (BlockStateDeserializeException $e) {
				LegacyState::requireMissing($in, $name, $e);
				$facing = $in->read5MinusHorizontalFacing();
			}
			return Face::ALL[$facing];
		}
		if ($name === self::DOUBLE) {
			try {
				$double = $in->readBool(self::DOUBLE);
			} catch (BlockStateDeserializeException $e) {
				LegacyState::requireMissing($in, $name, $e);
				return $in->readString(Names::MC_VERTICAL_HALF) === "double";
			}
			if ($in->readString(Names::MC_VERTICAL_HALF) === "double") {
				throw $in->badValueException(Names::MC_VERTICAL_HALF, "double", "Legacy and current slab states cannot be mixed");
			}
			return $double;
		}
		try {
			$half = $in->readString(Names::MC_VERTICAL_HALF);
		} catch (BlockStateDeserializeException $e) {
			if ($slab) {
				throw $e;
			}
			LegacyState::requireMissing($in, $name, $e);
			return $in->readBool(Names::UPSIDE_DOWN_BIT) ? "top" : "bottom";
		}
		if ($slab && $half === "double") {
			return "bottom";
		}
		if ($half !== "top" && $half !== "bottom") {
			throw $in->badValueException($name, $half);
		}
		return $half;
	}

	public function deserialize(object $block, BlockStateReader $in) : void
	{
		$value = self::read($in, $this->name, $block instanceof Slab);
		if ($this->name === self::DOUBLE) {
			if ($value) {
				$block->setSlabType(SlabType::DOUBLE);
			}
		} elseif ($this->name === Names::MC_CARDINAL_DIRECTION) {
			$block->setFacing(array_search($value, Face::ALL, true));
		} elseif ($block instanceof Slab) {
			$block->setSlabType($value === "top" ? SlabType::TOP : SlabType::BOTTOM);
		} elseif ($block instanceof Stair) {
			$block->setUpsideDown($value === "top");
		} else {
			$block->setTop($value === "top");
		}
	}

	public function serialize(object $block, BlockStateWriter $out) : void
	{
		if ($this->name === self::DOUBLE) {
			$out->writeBool(self::DOUBLE, $block->getSlabType() === SlabType::DOUBLE);
		} elseif ($this->name === Names::MC_CARDINAL_DIRECTION) {
			$out->writeCardinalHorizontalFacing($block->getFacing());
		} else {
			$top = match (true) {
				$block instanceof NexlySlab, $block instanceof NexlyWoodenSlab, $block instanceof NexlyCopperSlab => $block->isTopHalf(),
				$block instanceof Slab => $block->getSlabType() === SlabType::TOP,
				$block instanceof Stair => $block->isUpsideDown(),
				default => $block->isTop(),
			};
			$out->writeString(Names::MC_VERTICAL_HALF, $top ? "top" : "bottom");
		}
	}
}
