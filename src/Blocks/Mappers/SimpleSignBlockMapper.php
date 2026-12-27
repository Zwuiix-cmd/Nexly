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
use pocketmine\block\FloorSign;
use pocketmine\data\bedrock\block\BlockStateNames as StateNames;
use pocketmine\math\Vector3;
use RuntimeException;

class SimpleSignBlockMapper extends BlockMapper
{
	public const FLOOR_GEOMETRY = NexlyGeometry::FLOOR_SIGN;
	public const WALL_GEOMETRY = NexlyGeometry::WALL_SIGN;

	public static function floorGeometry() : GeometryBlockComponent
	{
		$geometry = new GeometryBlockComponent(self::FLOOR_GEOMETRY);
		for ($rotation = 0; $rotation < 16; ++$rotation) {
			$geometry->add("rotation_" . $rotation, MolangHelper::stateEquals(StateNames::GROUND_SIGN_DIRECTION, $rotation));
		}
		return $geometry;
	}

	public function map(Builder $builder, Block $block, array $states) : Permutation
	{
		if ($block instanceof FloorSign) {
			$box = new BoxCollision(new Vector3(-4, 0, -4), new Vector3(8, 16, 8));

			return Permutation::create(MolangHelper::stateEquals(StateNames::GROUND_SIGN_DIRECTION, $states[StateNames::GROUND_SIGN_DIRECTION]))
				->addComponent(new CollisionBoxBlockComponent(false))
				->addComponent(new SelectionBoxBlockComponent(true, [$box]));
		}

		$direction = $states[StateNames::FACING_DIRECTION];
		$rotation = match ($direction) {
			2 => 180,
			3 => 0,
			4 => 270,
			5 => 90,
			default => throw new RuntimeException("Invalid wall sign direction")
		};

		$box = new BoxCollision(new Vector3(-8, 4.5, -8), new Vector3(16, 8, 2));

		return Permutation::create(MolangHelper::stateEquals(StateNames::FACING_DIRECTION, $direction))
			->addComponent(new CollisionBoxBlockComponent(false))
			->addComponent(new SelectionBoxBlockComponent(true, [$box]))
			->addComponent(new TransformationBlockComponent(rotation: new Vector3(0, $rotation, 0)));
	}
}
