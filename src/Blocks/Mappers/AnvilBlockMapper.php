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
use Nexly\Blocks\Components\SelectionBoxBlockComponent;
use Nexly\Blocks\Components\TransformationBlockComponent;
use Nexly\Blocks\Components\Types\BoxCollision;
use Nexly\Blocks\Permutations\Permutation;
use Nexly\Helpers\MolangHelper;
use pocketmine\block\Block;
use pocketmine\data\bedrock\block\BlockStateNames as StateNames;
use pocketmine\data\bedrock\block\BlockStateStringValues as StateValues;
use pocketmine\math\Vector3;
use RuntimeException;

class AnvilBlockMapper extends BlockMapper
{
	public function map(Builder $builder, Block $block, array $states) : Permutation
	{
		$direction = $states[StateNames::MC_CARDINAL_DIRECTION];
		$rotation = match ($direction) {
			StateValues::MC_CARDINAL_DIRECTION_SOUTH => 0,
			StateValues::MC_CARDINAL_DIRECTION_WEST => 270,
			StateValues::MC_CARDINAL_DIRECTION_NORTH => 180,
			StateValues::MC_CARDINAL_DIRECTION_EAST => 90,
			default => throw new RuntimeException("Invalid anvil direction")
		};

		// Bedrock applies the block transform to both boxes and the geometry.
		$collision = new BoxCollision(new Vector3(-6, 0, -8), new Vector3(12, 16, 16));
		$condition = MolangHelper::stateEquals(StateNames::MC_CARDINAL_DIRECTION, $direction);

		return Permutation::create($condition)
			->addComponent(new CollisionBoxBlockComponent(true, [$collision]))
			->addComponent(new SelectionBoxBlockComponent(true, [$collision]))
			->addComponent(new TransformationBlockComponent(rotation: new Vector3(0, $rotation, 0)));
	}
}
