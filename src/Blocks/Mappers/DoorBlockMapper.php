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
use pocketmine\block\CopperDoor;
use pocketmine\block\Door;
use pocketmine\block\utils\WoodMaterial;
use pocketmine\block\utils\WoodType;
use pocketmine\data\bedrock\block\BlockStateNames as StateNames;
use pocketmine\data\bedrock\block\BlockStateStringValues as StateValues;
use pocketmine\math\Vector3;
use RuntimeException;
use function strtolower;

class DoorBlockMapper extends BlockMapper
{
	public static function icon(Door $block) : string
	{
		if ($block instanceof WoodMaterial) {
			return $block->getWoodType() === WoodType::OAK ? "wooden_door" : strtolower($block->getWoodType()->name) . "_door";
		}
		return $block instanceof CopperDoor ? "copper_door" : "iron_door";
	}

	public static function materials(string $icon) : MaterialInstancesBlockComponent
	{
		$key = "nexly_" . $icon;
		$render = RenderMethod::ALPHA_TEST_SINGLE_SIDED;
		return new MaterialInstancesBlockComponent([
			new Material($key . "_lower", target: "lower", renderMethod: $render),
			new Material($key . "_upper", target: "upper", renderMethod: $render)
		]);
	}

	public static function geometry(bool $mirror, bool $top = false) : GeometryBlockComponent
	{
		return (new GeometryBlockComponent(NexlyGeometry::DOOR))
			->add("left", !$top && !$mirror)
			->add("right", !$top && $mirror)
			->add("left_upper", $top && !$mirror)
			->add("right_upper", $top && $mirror);
	}

	public function map(Builder $builder, Block $block, array $states) : Permutation
	{
		$dir = $states[StateNames::MC_CARDINAL_DIRECTION];
		$part = $states["minecraft:multi_block_part"];
		$top = $part === 1;
		$hinge = $states[StateNames::DOOR_HINGE_BIT];
		$open = $states[StateNames::OPEN_BIT];

		$expr = MolangHelper::and(
			MolangHelper::stateEquals(StateNames::MC_CARDINAL_DIRECTION, $dir),
			MolangHelper::stateEquals("minecraft:multi_block_part", $part),
			MolangHelper::stateEquals(StateNames::DOOR_HINGE_BIT, $hinge),
			MolangHelper::stateEquals(StateNames::OPEN_BIT, $open)
		);

		// The east state is PocketMine north. Its closed leaf occupies the south edge.
		$rotation = match ($dir) {
			StateValues::MC_CARDINAL_DIRECTION_EAST => 0,
			StateValues::MC_CARDINAL_DIRECTION_NORTH => 90,
			StateValues::MC_CARDINAL_DIRECTION_WEST => 180,
			StateValues::MC_CARDINAL_DIRECTION_SOUTH => 270,
			default => throw new RuntimeException("Invalid door direction")
		};
		if ($open) {
			$rotation = ($rotation + ($hinge ? 90 : 270)) % 360;
		}
		// Bedrock leaves are 0.1825 blocks thick, including the interaction box.
		$box = new BoxCollision(new Vector3(-8, 0, 5.08), new Vector3(16, 16, 2.92));
		return Permutation::create($expr)
			->addComponent(self::geometry($hinge !== $open, $top))
			->addComponent(new CollisionBoxBlockComponent(true, [$box]))
			->addComponent(new SelectionBoxBlockComponent(true, [$box]))
			->addComponent(new TransformationBlockComponent(rotation: new Vector3(0, $rotation, 0)));
	}
}
