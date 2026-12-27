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

class BellBlockMapper extends BlockMapper
{
	public function map(Builder $builder, Block $block, array $states) : Permutation
	{
		$direction = $states[StateNames::MC_CARDINAL_DIRECTION];
		$attachment = $states[StateNames::ATTACHMENT];

		$rotation = match ($direction) {
			StateValues::MC_CARDINAL_DIRECTION_SOUTH => 0,
			StateValues::MC_CARDINAL_DIRECTION_WEST => 270,
			StateValues::MC_CARDINAL_DIRECTION_NORTH => 180,
			StateValues::MC_CARDINAL_DIRECTION_EAST => 90,
			default => throw new RuntimeException("Invalid bell direction")
		};

		$collision = match ($attachment) {
			StateValues::ATTACHMENT_STANDING => new BoxCollision(new Vector3(-8, 0, -4), new Vector3(16, 13, 8)),
			StateValues::ATTACHMENT_HANGING => new BoxCollision(new Vector3(-4, 4, -4), new Vector3(8, 12, 8)),
			StateValues::ATTACHMENT_SIDE => new BoxCollision(new Vector3(-4, 4, -8), new Vector3(8, 11, 13)),
			StateValues::ATTACHMENT_MULTIPLE => new BoxCollision(new Vector3(-4, 4, -8), new Vector3(8, 11, 16)),
			default => throw new RuntimeException("Invalid bell attachment")
		};
		$selection = $attachment === StateValues::ATTACHMENT_MULTIPLE
			? new BoxCollision(new Vector3(-4, 4, -8), new Vector3(8, 12, 16))
			: $collision;

		$geometry = (new GeometryBlockComponent(NexlyGeometry::BELL))
			->add(StateValues::ATTACHMENT_STANDING, $attachment === StateValues::ATTACHMENT_STANDING)
			->add(StateValues::ATTACHMENT_HANGING, $attachment === StateValues::ATTACHMENT_HANGING)
			->add(StateValues::ATTACHMENT_SIDE, $attachment === StateValues::ATTACHMENT_SIDE)
			->add(StateValues::ATTACHMENT_MULTIPLE, $attachment === StateValues::ATTACHMENT_MULTIPLE);

		$condition = MolangHelper::and(
			MolangHelper::stateEquals(StateNames::MC_CARDINAL_DIRECTION, $direction),
			MolangHelper::stateEquals(StateNames::ATTACHMENT, $attachment)
		);

		return Permutation::create($condition)
			->addComponent($geometry)
			->addComponent(new CollisionBoxBlockComponent(true, [$collision]))
			->addComponent(new SelectionBoxBlockComponent(true, [$selection]))
			->addComponent(new TransformationBlockComponent(rotation: new Vector3(0, $rotation, 0)));
	}
}
