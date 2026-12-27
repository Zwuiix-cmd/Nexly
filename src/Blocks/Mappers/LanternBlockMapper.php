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
use Nexly\Blocks\Components\Types\BoxCollision;
use Nexly\Blocks\Components\Types\NexlyGeometry;
use Nexly\Blocks\Permutations\Permutation;
use Nexly\Helpers\MolangHelper;
use pocketmine\block\Block;
use pocketmine\data\bedrock\block\BlockStateNames as StateNames;
use pocketmine\math\Vector3;

class LanternBlockMapper extends BlockMapper
{
	public function map(Builder $builder, Block $block, array $states) : Permutation
	{
		$hanging = $states[StateNames::HANGING];
		$box = new BoxCollision(new Vector3(-3, $hanging ? 2 : 0, -3), new Vector3(6, 8, 6));
		$geometry = (new GeometryBlockComponent(NexlyGeometry::LANTERN))
			->add("standing", !$hanging)
			->add("hanging", $hanging);

		return Permutation::create(MolangHelper::stateEquals(StateNames::HANGING, $hanging))
			->addComponent($geometry)
			->addComponent(new CollisionBoxBlockComponent(true, [$box]))
			->addComponent(new SelectionBoxBlockComponent(true, [$box]));
	}
}
