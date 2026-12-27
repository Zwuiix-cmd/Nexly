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
use Nexly\Blocks\Components\CollisionBoxBlockComponent;
use Nexly\Blocks\Components\TransformationBlockComponent;
use Nexly\Blocks\Components\Types\BoxCollision;
use Nexly\Blocks\Permutations\Permutation;
use Nexly\Helpers\MolangHelper;
use pocketmine\block\Block;
use pocketmine\data\bedrock\block\BlockStateNames as StateNames;
use pocketmine\data\bedrock\block\BlockStateStringValues as StateValues;
use pocketmine\math\Vector3;
use RuntimeException;

class StairBlockMapper extends BlockMapper
{
	public function map(Builder $builder, Block $block, array $states) : Permutation
	{
		$upsideDown = $states[StateNames::MC_VERTICAL_HALF] === "top";
		$direction = $states[StateNames::MC_CARDINAL_DIRECTION];
		$corner = $states[StateNames::MC_CORNER];

		$collisions = [new BoxCollision(new Vector3(-8, 0, -8), new Vector3(16, 8, 16))];

		$effOuterLeft = $upsideDown ? ($corner === StateValues::MC_CORNER_OUTER_RIGHT) : ($corner === StateValues::MC_CORNER_OUTER_LEFT);
		$effOuterRight = $upsideDown ? ($corner === StateValues::MC_CORNER_OUTER_LEFT) : ($corner === StateValues::MC_CORNER_OUTER_RIGHT);
		$effInnerLeft = $upsideDown ? ($corner === StateValues::MC_CORNER_INNER_RIGHT) : ($corner === StateValues::MC_CORNER_INNER_LEFT);
		$effInnerRight = $upsideDown ? ($corner === StateValues::MC_CORNER_INNER_LEFT) : ($corner === StateValues::MC_CORNER_INNER_RIGHT);

		// Adjacent top quarters have the same height and share one collision box.
		if ($effOuterLeft || $effOuterRight) {
			$collisions[] = new BoxCollision(new Vector3($effOuterLeft ? 0 : -8, 8, -8), new Vector3(8, 8, 8));
		} else {
			$collisions[] = new BoxCollision(new Vector3(-8, 8, -8), new Vector3(16, 8, 8));
		}
		if ($effInnerRight) {
			$collisions[] = new BoxCollision(new Vector3(-8, 8, 0), new Vector3(8, 8, 8)); // top_sw
		}
		if ($effInnerLeft) {
			$collisions[] = new BoxCollision(new Vector3(0, 8, 0), new Vector3(8, 8, 8)); // top_se
		}

		$expr = MolangHelper::and(
			MolangHelper::stateEquals(StateNames::MC_VERTICAL_HALF, $states[StateNames::MC_VERTICAL_HALF]),
			MolangHelper::stateEquals(StateNames::MC_CARDINAL_DIRECTION, $direction),
			MolangHelper::stateEquals(StateNames::MC_CORNER, $corner)
		);
		return Permutation::create($expr)
			->addComponent(new CollisionBoxBlockComponent(true, $collisions))
			->addComponent(new TransformationBlockComponent(
				rotation: new Vector3($upsideDown ? 180 : 0, match ($direction) {
					"east" => $upsideDown ? 90 : 270,
					"west" => $upsideDown ? 270 : 90,
					"south" => $upsideDown ? 0 : 180,
					"north" => $upsideDown ? 180 : 0,
					default => throw new RuntimeException("Invalid direction"),
				}, 0),
			));
	}
}
