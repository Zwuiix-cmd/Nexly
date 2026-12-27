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

declare(strict_types=1);

namespace Nexly\Blocks\Redstone;

use Nexly\Blocks\BlockBuilder;
use Nexly\Blocks\Components\CollisionBoxBlockComponent;
use Nexly\Blocks\Components\GeometryBlockComponent;
use Nexly\Blocks\Components\MaterialInstancesBlockComponent;
use Nexly\Blocks\Components\PlacementFilterBlockComponent;
use Nexly\Blocks\Components\SelectionBoxBlockComponent;
use Nexly\Blocks\Components\TransformationBlockComponent;
use Nexly\Blocks\Components\Types\BoxCollision;
use Nexly\Blocks\Components\Types\Material;
use Nexly\Blocks\Components\Types\PlacementCondition;
use Nexly\Blocks\Components\Types\PlacementFace;
use Nexly\Blocks\Components\Types\RenderMethod;
use Nexly\Blocks\Permutations\Permutation;
use Nexly\Blocks\Traits\BlockTrait;
use Nexly\Blocks\Traits\TraitId;
use Nexly\Blocks\Traits\TraitState;
use Nexly\Blocks\Traits\TraitStateId;
use Nexly\Helpers\MolangHelper;
use pocketmine\block\RedstoneComparator;
use pocketmine\block\RedstoneRepeater;
use pocketmine\block\RedstoneWire;
use pocketmine\block\utils\RedstoneWireConnectionType;
use pocketmine\data\bedrock\block\BlockStateNames as States;
use pocketmine\data\bedrock\block\BlockStateStringValues as Values;
use pocketmine\data\bedrock\block\convert\property\BoolProperty;
use pocketmine\data\bedrock\block\convert\property\CommonProperties;
use pocketmine\data\bedrock\block\convert\property\IntProperty;
use pocketmine\data\bedrock\block\convert\property\ValueFromStringProperty;
use pocketmine\data\bedrock\block\convert\property\ValueMappings;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;

final class RedstoneModels
{
	public static function apply(BlockBuilder $builder, RedstoneRepeater|RedstoneComparator|RedstoneWire $block) : void
	{
		$wire = $block instanceof RedstoneWire;
		$box = new BoxCollision(new Vector3(-8, 0, -8), new Vector3(16, $wire ? 1 : 2, 16));
		$builder->addComponent(new SelectionBoxBlockComponent(true, [$box]));
		$builder->addComponent(new CollisionBoxBlockComponent(!$wire, $wire ? [] : [$box]));
		$builder->addComponent(new PlacementFilterBlockComponent([new PlacementCondition([PlacementFace::UP])]));

		if ($wire) {
			self::applyWire($builder);
			return;
		}

		$repeater = $block instanceof RedstoneRepeater;
		$family = $repeater ? "repeater" : "comparator";
		$builder->addTrait(new BlockTrait(TraitId::PLACEMENT_DIRECTION, new TraitState(TraitStateId::CARDINAL_DIRECTION), rotationOffset: 180.0));
		$builder->addProperty(CommonProperties::getInstance()->horizontalFacingCardinal);
		$geometry = new GeometryBlockComponent("geometry.nexly_$family");
		if ($repeater) {
			self::applyRepeater($builder, $geometry);
		} else {
			self::applyComparator($builder, $geometry);
		}
		$builder->addComponent($geometry)->addComponent(self::diodeMaterials($family, false));
		$builder->setItemIcon("nexly_item_$family");
		$poweredState = $repeater ? States::POWERED_BIT : States::OUTPUT_LIT_BIT;
		$builder->addPermutation(Permutation::create(MolangHelper::stateEquals($poweredState, true))
			->addComponent(self::diodeMaterials($family, true)));
		// PocketMine's facing points at the input, while the unrotated model's output points north.
		foreach (["south" => 0, "east" => 90, "north" => 180, "west" => 270] as $face => $rotation) {
			$builder->addPermutation(Permutation::create(MolangHelper::stateEquals(States::MC_CARDINAL_DIRECTION, $face))
				->addComponent(new TransformationBlockComponent(rotation: new Vector3(0, $rotation, 0))));
		}
	}

	private static function applyRepeater(BlockBuilder $builder, GeometryBlockComponent $geometry) : void
	{
		$builder->addProperty(new BoolProperty(States::POWERED_BIT,
			static fn (RedstoneRepeater $block) : bool => $block->isPowered(),
			static fn (RedstoneRepeater $block, bool $value) => $block->setPowered($value)));
		$builder->addProperty(new IntProperty(States::REPEATER_DELAY, 0, 3,
			static fn (RedstoneRepeater $block) : int => $block->getDelay(),
			static fn (RedstoneRepeater $block, int $value) => $block->setDelay($value),
			offset: RedstoneRepeater::MIN_DELAY));
		$builder->addProperty(new BoolProperty(States::LOCKED,
			static fn (RedstoneRepeater $block) : bool => $block->isLocked(),
			static fn (RedstoneRepeater $block, bool $value) => $block->setLocked($value)));

		$locked = MolangHelper::stateEquals(States::LOCKED, true);
		for ($delay = 0; $delay <= 3; ++$delay) {
			$matchesDelay = MolangHelper::stateEquals(States::REPEATER_DELAY, $delay);
			$geometry->add("rear_$delay", MolangHelper::and($matchesDelay, MolangHelper::not($locked)));
			$geometry->add("lock_$delay", MolangHelper::and($matchesDelay, $locked));
		}
	}

	private static function applyComparator(BlockBuilder $builder, GeometryBlockComponent $geometry) : void
	{
		$builder->addProperty(new BoolProperty(States::OUTPUT_LIT_BIT,
			static fn (RedstoneComparator $block) : bool => $block->isPowered(),
			static fn (RedstoneComparator $block, bool $value) => $block->setPowered($value)));
		$builder->addProperty(new BoolProperty(States::OUTPUT_SUBTRACT_BIT,
			static fn (RedstoneComparator $block) : bool => $block->isSubtractMode(),
			static fn (RedstoneComparator $block, bool $value) => $block->setSubtractMode($value)));
		// Comparator signal strength lives in its block entity, outside the block state.
		$geometry->add("compare", MolangHelper::stateEquals(States::OUTPUT_SUBTRACT_BIT, false));
		$geometry->add("subtract", MolangHelper::stateEquals(States::OUTPUT_SUBTRACT_BIT, true));
	}

	private static function diodeMaterials(string $family, bool $powered) : MaterialInstancesBlockComponent
	{
		$top = "nexly_" . $family . "_top_" . ($powered ? "on" : "off");
		return new MaterialInstancesBlockComponent([
			new Material("smooth_stone_slab_side"),
			new Material("smooth_stone_slab_top", target: "bottom"),
			new Material($top, target: "top"),
			new Material($powered ? "redstone_torch_on" : "redstone_torch_off", target: "signal", renderMethod: RenderMethod::ALPHA_TEST),
			new Material("redstone_torch_on", target: "torch_on", renderMethod: RenderMethod::ALPHA_TEST),
			new Material("redstone_torch_off", target: "torch_off", renderMethod: RenderMethod::ALPHA_TEST),
			new Material("bedrock", target: "lock"),
		]);
	}

	private static function applyWire(BlockBuilder $builder) : void
	{
		$builder->addProperty(CommonProperties::getInstance()->analogRedstoneSignal);
		$geometry = new GeometryBlockComponent("geometry.nexly_redstone_wire");
		foreach ([
			Facing::NORTH => ["north", States::REDSTONE_NORTH],
			Facing::SOUTH => ["south", States::REDSTONE_SOUTH],
			Facing::WEST => ["west", States::REDSTONE_WEST],
			Facing::EAST => ["east", States::REDSTONE_EAST],
		] as $face => [$name, $state]) {
			$builder->addProperty(new ValueFromStringProperty($state,
				ValueMappings::getInstance()->redstoneWireConnectionType,
				static fn (RedstoneWire $block) : RedstoneWireConnectionType => $block->getConnection($face),
				static fn (RedstoneWire $block, RedstoneWireConnectionType $value) => $block->setConnection($face, $value)));
			$geometry->add($name, MolangHelper::stateNotEquals($state, Values::REDSTONE_EAST_NONE));
			$geometry->add($name . "_up", MolangHelper::stateEquals($state, Values::REDSTONE_EAST_UP));
		}
		$builder->addComponent($geometry)->setItemIcon("nexly_item_redstone_dust");
		for ($strength = 0; $strength <= 15; ++$strength) {
			$material = new MaterialInstancesBlockComponent([
				new Material("nexly_dust_cross_$strength", renderMethod: RenderMethod::ALPHA_TEST, ambientOcclusion: 0.0, faceDimming: false),
				new Material("nexly_dust_line_$strength", target: "climb", renderMethod: RenderMethod::ALPHA_TEST, ambientOcclusion: 0.0, faceDimming: false)
			]);
			if ($strength === 0) {
				$builder->addComponent($material);
			} else {
				$builder->addPermutation(Permutation::create(MolangHelper::stateEquals(States::REDSTONE_SIGNAL, $strength))->addComponent($material));
			}
		}
	}
}
