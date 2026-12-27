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

namespace Nexly\Blocks\Components\Types;

use pocketmine\nbt\NBT;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\ListTag;
use function array_map;
use function count;

class PlacementCondition
{
	/**
	 * @param list<string>               $allowedFaces
	 * @param list<string|NbtDescriptor> $blockFilter
	 */
	public function __construct(
		protected array $allowedFaces = [],
		protected array $blockFilter = []
	) {
		if (count($blockFilter) > 64) {
			throw new \InvalidArgumentException("A placement condition can have up to 64 block filters.");
		}
		$filters = [];
		foreach ($blockFilter as $filter) {
			$filters[] = $filter instanceof NbtDescriptor ? $filter : new NbtDescriptor($filter);
		}
		$this->blockFilter = $filters;
	}

	public function toNBT() : CompoundTag
	{
		$condition = CompoundTag::create();

		$faceFlags = [
			PlacementFace::DOWN => 1 << 0,
			PlacementFace::UP => 1 << 1,
			PlacementFace::NORTH => 1 << 2,
			PlacementFace::SOUTH => 1 << 3,
			PlacementFace::WEST => 1 << 4,
			PlacementFace::EAST => 1 << 5,
		];
		$allowedFaces = $this->allowedFaces === [] ? 0b111111 : 0;
		foreach ($this->allowedFaces as $face) {
			if ($face === PlacementFace::ALL) {
				$allowedFaces |= 0b111111;
			} elseif ($face === PlacementFace::SIDE) {
				$allowedFaces |= $faceFlags[PlacementFace::NORTH] | $faceFlags[PlacementFace::SOUTH] | $faceFlags[PlacementFace::WEST] | $faceFlags[PlacementFace::EAST];
			} elseif (isset($faceFlags[$face])) {
				$allowedFaces |= $faceFlags[$face];
			} else {
				throw new \InvalidArgumentException("Unknown allowed placement face: " . $face);
			}
		}
		$condition->setTag('allowed_faces', new ByteTag($allowedFaces));
		if (!empty($this->blockFilter)) {
			$condition->setTag('block_filters', new ListTag(
				array_map(fn (NbtDescriptor $filter) => $filter->toNBT(), $this->blockFilter),
				NBT::TAG_Compound
			));
		}

		return $condition;
	}
}
