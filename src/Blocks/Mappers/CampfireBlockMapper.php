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
use Nexly\Blocks\Components\MaterialInstancesBlockComponent;
use Nexly\Blocks\Components\SelectionBoxBlockComponent;
use Nexly\Blocks\Components\TransformationBlockComponent;
use Nexly\Blocks\Components\Types\BoxCollision;
use Nexly\Blocks\Components\Types\Material;
use Nexly\Blocks\Components\Types\NexlyGeometry;
use Nexly\Blocks\Components\Types\RenderMethod;
use Nexly\Blocks\Permutations\Permutation;
use Nexly\Helpers\MolangHelper;
use pocketmine\block\Block;
use pocketmine\block\Campfire;
use pocketmine\block\SoulCampfire;
use pocketmine\data\bedrock\block\BlockStateNames as StateNames;
use pocketmine\data\bedrock\block\BlockStateStringValues as StateValues;
use pocketmine\math\Vector3;
use RuntimeException;

class CampfireBlockMapper extends BlockMapper
{
	/** @param Campfire $block */
	public function map(Builder $builder, Block $block, array $states) : Permutation
	{
		$direction = $states[StateNames::MC_CARDINAL_DIRECTION];
		$extinguished = $states[StateNames::EXTINGUISHED];
		$lit = !$extinguished;
		$rotation = match ($direction) {
			StateValues::MC_CARDINAL_DIRECTION_SOUTH => 0,
			StateValues::MC_CARDINAL_DIRECTION_WEST => 270,
			StateValues::MC_CARDINAL_DIRECTION_NORTH => 180,
			StateValues::MC_CARDINAL_DIRECTION_EAST => 90,
			default => throw new RuntimeException("Invalid campfire direction")
		};

		$state = clone $block;
		$state->setLit($lit);
		$logTexture = $lit ? ($block instanceof SoulCampfire ? "soul_campfire_log_lit" : "campfire_log_lit") : "campfire_log";
		$fireTexture = $block instanceof SoulCampfire ? "soul_campfire_fire" : "campfire_fire";

		$box = new BoxCollision(new Vector3(-8, 0, -8), new Vector3(16, 7, 16));
		$geometry = (new GeometryBlockComponent(NexlyGeometry::CAMPFIRE))->add("flame", $lit);
		$condition = MolangHelper::and(
			MolangHelper::stateEquals(StateNames::MC_CARDINAL_DIRECTION, $direction),
			MolangHelper::stateEquals(StateNames::EXTINGUISHED, $extinguished)
		);

		return Permutation::create($condition)
			->addComponent($geometry)
			->addComponent(new CollisionBoxBlockComponent(true, [$box]))
			->addComponent(new SelectionBoxBlockComponent(true, [$box]))
			->addComponent(new LightEmissionBlockComponent($state->getLightLevel()))
			->addComponent(new MaterialInstancesBlockComponent([
				new Material($logTexture, target: "logs", renderMethod: RenderMethod::ALPHA_TEST),
				new Material($fireTexture, target: "fire", renderMethod: RenderMethod::ALPHA_TEST)
			]))
			->addComponent(new TransformationBlockComponent(rotation: new Vector3(0, $rotation, 0)));
	}
}
