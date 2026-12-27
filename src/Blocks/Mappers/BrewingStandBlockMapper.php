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
use Nexly\Blocks\Components\GeometryBlockComponent;
use Nexly\Blocks\Components\Types\NexlyGeometry;
use Nexly\Blocks\Permutations\Permutation;
use Nexly\Helpers\MolangHelper;
use pocketmine\block\Block;
use pocketmine\data\bedrock\block\BlockStateNames as StateNames;

class BrewingStandBlockMapper extends BlockMapper
{
	public function map(Builder $builder, Block $block, array $states) : Permutation
	{
		$a = $states[StateNames::BREWING_STAND_SLOT_A_BIT];
		$b = $states[StateNames::BREWING_STAND_SLOT_B_BIT];
		$c = $states[StateNames::BREWING_STAND_SLOT_C_BIT];

		$geometry = (new GeometryBlockComponent(NexlyGeometry::BREWING_STAND))
			->add("bottle_a", $a)
			->add("bottle_b", $b)
			->add("bottle_c", $c);

		return Permutation::create(MolangHelper::and(
			MolangHelper::stateEquals(StateNames::BREWING_STAND_SLOT_A_BIT, $a),
			MolangHelper::stateEquals(StateNames::BREWING_STAND_SLOT_B_BIT, $b),
			MolangHelper::stateEquals(StateNames::BREWING_STAND_SLOT_C_BIT, $c)
		))->addComponent($geometry);
	}
}
