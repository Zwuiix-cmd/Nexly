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
use Nexly\Blocks\Components\Types\BoxCollision;
use Nexly\Blocks\Components\Types\Face;
use Nexly\Blocks\Components\Types\Geometry;
use Nexly\Blocks\Permutations\Permutation;
use Nexly\Helpers\MolangHelper;
use pocketmine\block\Block;
use pocketmine\block\SimplePressurePlate;
use pocketmine\data\bedrock\block\BlockStateNames as StateNames;
use pocketmine\math\Vector3;

class PressurePlateBlockMapper extends BlockMapper
{
	public function map(Builder $builder, Block $block, array $states) : Permutation
	{
		$power = $states[StateNames::REDSTONE_SIGNAL];
		$pressed = $power > 0;
		$box = new BoxCollision(new Vector3(-7, 0, -7), new Vector3(14, $pressed ? 0.5 : 1, 14));

		return Permutation::create(MolangHelper::stateEquals(StateNames::REDSTONE_SIGNAL, $power))
			->addComponent(new GeometryBlockComponent($pressed ? Geometry::PRESSURE_PLATE_DOWN : Geometry::PRESSURE_PLATE_UP))
			->addComponent(new CollisionBoxBlockComponent(false))
			->addComponent(new SelectionBoxBlockComponent(true, [$box]))
			->addComponent(new RedstoneProducerBlockComponent($block instanceof SimplePressurePlate && $pressed ? 15 : $power, stronglyPoweredFace: Face::DOWN));
	}
}
