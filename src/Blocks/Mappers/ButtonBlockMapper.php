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
use Nexly\Blocks\Components\RedstoneProducerBlockComponent;
use Nexly\Blocks\Components\SelectionBoxBlockComponent;
use Nexly\Blocks\Components\TransformationBlockComponent;
use Nexly\Blocks\Components\Types\BoxCollision;
use Nexly\Blocks\Components\Types\Face;
use Nexly\Blocks\Components\Types\Geometry;
use Nexly\Blocks\Permutations\Permutation;
use Nexly\Helpers\MolangHelper;
use pocketmine\block\Block;
use pocketmine\data\bedrock\block\BlockStateNames as StateNames;
use pocketmine\math\Vector3;
use RuntimeException;

class ButtonBlockMapper extends BlockMapper
{
	public function map(Builder $builder, Block $block, array $states) : Permutation
	{
		$direction = $states[StateNames::FACING_DIRECTION];
		$pressed = $states[StateNames::BUTTON_PRESSED_BIT];

		$rotation = match ($direction) {
			0 => new Vector3(180, 0, 0),
			1 => new Vector3(0, 0, 0),
			2 => new Vector3(270, 0, 0),
			3 => new Vector3(270, 180, 0),
			4 => new Vector3(0, 90, 90),
			5 => new Vector3(0, 270, 270),
			default => throw new RuntimeException("Invalid button direction")
		};

		$box = new BoxCollision(new Vector3(-3, 0, -2), new Vector3(6, $pressed ? 1 : 2, 4));
		$condition = MolangHelper::and(
			MolangHelper::stateEquals(StateNames::FACING_DIRECTION, $direction),
			MolangHelper::stateEquals(StateNames::BUTTON_PRESSED_BIT, $pressed)
		);

		return Permutation::create($condition)
			->addComponent(new GeometryBlockComponent($pressed ? Geometry::BUTTON_PRESSED : Geometry::BUTTON))
			->addComponent(new CollisionBoxBlockComponent(false))
			->addComponent(new SelectionBoxBlockComponent(true, [$box]))
			->addComponent(new TransformationBlockComponent(rotation: $rotation))
			->addComponent(new RedstoneProducerBlockComponent($pressed ? 15 : 0, stronglyPoweredFace: Face::DOWN, transformRelative: true));
	}
}
