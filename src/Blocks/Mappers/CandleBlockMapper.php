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
use Nexly\Blocks\Components\LightEmissionBlockComponent;
use Nexly\Blocks\Components\SelectionBoxBlockComponent;
use Nexly\Blocks\Components\Types\BoxCollision;
use Nexly\Blocks\Components\Types\NexlyGeometry;
use Nexly\Blocks\Permutations\Permutation;
use Nexly\Helpers\MolangHelper;
use pocketmine\block\Block;
use pocketmine\data\bedrock\block\BlockStateNames as StateNames;
use pocketmine\math\Vector3;
use RuntimeException;

class CandleBlockMapper extends BlockMapper
{
	public function map(Builder $builder, Block $block, array $states) : Permutation
	{
		$state = $states[StateNames::CANDLES];
		$lit = $states[StateNames::LIT];

		$box = match ($state) {
			0 => new BoxCollision(new Vector3(-1, 0, -1), new Vector3(2, 6, 2)),
			1 => new BoxCollision(new Vector3(-3, 0, -1), new Vector3(6, 6, 3)),
			2 => new BoxCollision(new Vector3(-2, 0, -2), new Vector3(5, 6, 5)),
			3 => new BoxCollision(new Vector3(-3, 0, -3), new Vector3(6, 6, 5)),
			default => throw new RuntimeException("Invalid candle count")
		};

		$count = $state + 1;
		$geometry = new GeometryBlockComponent($lit ? NexlyGeometry::CANDLE . "_lit" : NexlyGeometry::CANDLE);
		for ($variant = 1; $variant <= 4; ++$variant) {
			$geometry->add("candles_" . $variant, $count === $variant);
		}

		$condition = MolangHelper::and(
			MolangHelper::stateEquals(StateNames::CANDLES, $state),
			MolangHelper::stateEquals(StateNames::LIT, $lit)
		);

		return Permutation::create($condition)
			->addComponent($geometry)
			->addComponent(new CollisionBoxBlockComponent(true, [$box]))
			->addComponent(new SelectionBoxBlockComponent(true, [$box]))
			->addComponent(new LightEmissionBlockComponent($lit ? 3 * $count : 0));
	}
}
