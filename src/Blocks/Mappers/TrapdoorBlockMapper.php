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

namespace Nexly\Blocks\Mappers;

use Nexly\Blocks\BlockBuilder as Builder;
use Nexly\Blocks\Components\TransformationBlockComponent;
use Nexly\Blocks\Permutations\Permutation;
use Nexly\Helpers\MolangHelper;
use pocketmine\block\Block;
use pocketmine\data\bedrock\block\BlockStateNames as StateNames;
use pocketmine\math\Vector3;
use RuntimeException;

class TrapdoorBlockMapper extends BlockMapper
{
	public function map(Builder $builder, Block $block, array $states) : Permutation
	{
		$dir = $states[StateNames::MC_CARDINAL_DIRECTION];
		$top = $states[StateNames::MC_VERTICAL_HALF] === "top";
		$open = $states[StateNames::OPEN_BIT];

		$expr = MolangHelper::and(
			MolangHelper::stateEquals(StateNames::MC_CARDINAL_DIRECTION, $dir),
			MolangHelper::stateEquals(StateNames::OPEN_BIT, $open),
			MolangHelper::stateEquals(StateNames::MC_VERTICAL_HALF, $states[StateNames::MC_VERTICAL_HALF])
		);
		return Permutation::create($expr)
			->addComponent(new TransformationBlockComponent(rotation: match (true) {
				!$top && !$open && $dir === "north" => new Vector3(0, 0, 0),      // North
				!$top && !$open && $dir === "south" => new Vector3(0, 180, 0),    // South
				!$top && !$open && $dir === "west" => new Vector3(0, 90, 0),     // West
				!$top && !$open && $dir === "east" => new Vector3(0, -90, 0),    // East

				!$top && $open && $dir === "north" => new Vector3(90, 180, 0),    // North
				!$top && $open && $dir === "south" => new Vector3(90, 0, 0),      // South
				!$top && $open && $dir === "west" => new Vector3(0, -90, 90),    // West
				!$top && $open && $dir === "east" => new Vector3(180, 90, 90),   // East

				$top && !$open && $dir === "north" => new Vector3(0, 0, 180),     // North
				$top && !$open && $dir === "south" => new Vector3(180, 0, 0),     // South
				$top && !$open && $dir === "west" => new Vector3(180, -90, 0),   // West
				$top && !$open && $dir === "east" => new Vector3(180, 90, 0),    // East

				$top && $open && $dir === "north" => new Vector3(90, 180, 0),     // North
				$top && $open && $dir === "south" => new Vector3(90, 0, 180),     // South
				$top && $open && $dir === "west" => new Vector3(0, 90, 90),      // West
				$top && $open && $dir === "east" => new Vector3(180, -90, 90),   // East

				default => throw new RuntimeException("Invalid direction state")
			}));
	}
}
