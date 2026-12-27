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
use Nexly\Blocks\Components\GeometryBlockComponent;
use Nexly\Blocks\Components\SelectionBoxBlockComponent;
use Nexly\Blocks\Components\TransformationBlockComponent;
use Nexly\Blocks\Components\Types\BoxCollision;
use Nexly\Blocks\Components\Types\NexlyGeometry;
use Nexly\Blocks\Permutations\Permutation;
use Nexly\Helpers\MolangHelper;
use pocketmine\block\Block;
use pocketmine\data\bedrock\block\BlockStateNames as StateNames;
use pocketmine\data\bedrock\block\BlockStateStringValues as StateValues;
use pocketmine\math\Vector3;
use RuntimeException;

class TorchBlockMapper extends BlockMapper
{
	public const FLOOR_GEOMETRY = NexlyGeometry::TORCH;
	public const WALL_GEOMETRY = NexlyGeometry::WALL_TORCH;

	public function map(Builder $builder, Block $block, array $states) : Permutation
	{
		$facing = $states[StateNames::TORCH_FACING_DIRECTION];
		$upright = $facing === StateValues::TORCH_FACING_DIRECTION_TOP || $facing === StateValues::TORCH_FACING_DIRECTION_UNKNOWN;
		$rotation = match ($facing) {
			StateValues::TORCH_FACING_DIRECTION_TOP,
			StateValues::TORCH_FACING_DIRECTION_UNKNOWN,
			StateValues::TORCH_FACING_DIRECTION_NORTH => 0,
			StateValues::TORCH_FACING_DIRECTION_WEST => 90,
			StateValues::TORCH_FACING_DIRECTION_SOUTH => 180,
			StateValues::TORCH_FACING_DIRECTION_EAST => 270,
			default => throw new RuntimeException("Invalid torch direction")
		};

		$box = $upright
			? new BoxCollision(new Vector3(-1.6, 0, -1.6), new Vector3(3.2, 9.6, 3.2))
			: new BoxCollision(new Vector3(-2.4, 3.2, -8), new Vector3(4.8, 9.6, 4.8));

		$condition = MolangHelper::stateEquals(StateNames::TORCH_FACING_DIRECTION, $facing);
		return Permutation::create($condition)
			->addComponent(new GeometryBlockComponent($upright ? self::FLOOR_GEOMETRY : self::WALL_GEOMETRY))
			->addComponent(new CollisionBoxBlockComponent(false))
			->addComponent(new SelectionBoxBlockComponent(true, [$box]))
			->addComponent(new TransformationBlockComponent(rotation: new Vector3(0, $rotation, 0)));
	}
}
