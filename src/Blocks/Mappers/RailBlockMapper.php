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
use pocketmine\block\ActivatorRail;
use pocketmine\block\Block;
use pocketmine\block\DetectorRail;
use pocketmine\block\PoweredRail;
use pocketmine\data\bedrock\block\BlockLegacyMetadata as Metadata;
use pocketmine\data\bedrock\block\BlockStateNames as StateNames;
use pocketmine\math\Vector3;
use RuntimeException;

class RailBlockMapper extends BlockMapper
{
	/**
	 * @param bool $alternate curved sprite for a normal rail, powered sprite for the other families
	 */
	public static function getBaseMaterials(Block $block, bool $alternate = false) : MaterialInstancesBlockComponent
	{
		$texture = match (true) {
			$block instanceof PoweredRail => $alternate ? "rail_golden_powered" : "rail_golden",
			$block instanceof DetectorRail => $alternate ? "rail_detector_powered" : "rail_detector",
			$block instanceof ActivatorRail => $alternate ? "rail_activator_powered" : "rail_activator",
			default => $alternate ? "rail_normal_turned" : "rail_normal",
		};

		// Single sided: the geometry already has an up and a down face.
		return new MaterialInstancesBlockComponent([new Material($texture, renderMethod: RenderMethod::ALPHA_TEST_SINGLE_SIDED, ambientOcclusion: 0.0, faceDimming: false)]);
	}

	public function map(Builder $builder, Block $block, array $states) : Permutation
	{
		$shape = $states[StateNames::RAIL_DIRECTION];
		[$bone, $rotation] = match ($shape) {
			Metadata::RAIL_STRAIGHT_NORTH_SOUTH => ["flat", 0],
			Metadata::RAIL_STRAIGHT_EAST_WEST => ["flat", 270],
			Metadata::RAIL_ASCENDING_EAST => ["ascending", 270],
			Metadata::RAIL_ASCENDING_WEST => ["ascending", 90],
			Metadata::RAIL_ASCENDING_NORTH => ["ascending", 0],
			Metadata::RAIL_ASCENDING_SOUTH => ["ascending", 180],
			Metadata::RAIL_CURVE_SOUTHEAST => ["flat", 0],
			Metadata::RAIL_CURVE_SOUTHWEST => ["flat", 270],
			Metadata::RAIL_CURVE_NORTHWEST => ["flat", 180],
			Metadata::RAIL_CURVE_NORTHEAST => ["flat", 90],
			default => throw new RuntimeException("Invalid rail direction")
		};

		$condition = MolangHelper::stateEquals(StateNames::RAIL_DIRECTION, $shape);
		$powered = $states[StateNames::RAIL_DATA_BIT] ?? null;
		if ($powered !== null) {
			$condition = MolangHelper::and($condition, MolangHelper::stateEquals(StateNames::RAIL_DATA_BIT, $powered));
		}

		$geometry = (new GeometryBlockComponent(NexlyGeometry::RAIL))
			->add("flat", $bone === "flat")
			->add("ascending", $bone === "ascending");

		// Shapes past the last slope are curves, which only the normal rail has.
		$alternate = $powered ?? $shape >= Metadata::RAIL_CURVE_SOUTHEAST;

		$box = new BoxCollision(new Vector3(-8, 0, -8), new Vector3(16, $bone === "ascending" ? 8 : 2, 16));

		return Permutation::create($condition)
			->addComponent($geometry)
			->addComponent(self::getBaseMaterials($block, (bool) $alternate))
			->addComponent(new CollisionBoxBlockComponent(false))
			->addComponent(new SelectionBoxBlockComponent(true, [$box]))
			->addComponent(new TransformationBlockComponent(rotation: new Vector3(0, $rotation, 0)));
	}
}
