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

namespace Nexly\Blocks;

use Nexly\Blocks\BlockBuilder as Builder;
use Nexly\Blocks\Components\BlockComponentIds;
use Nexly\Blocks\Components\CollisionBoxBlockComponent;
use Nexly\Blocks\Components\EmbeddedVisualBlockComponent;
use Nexly\Blocks\Components\FlowerPottableBlockComponent;
use Nexly\Blocks\Components\GeometryBlockComponent;
use Nexly\Blocks\Components\ItemVisualBlockComponent;
use Nexly\Blocks\Components\LeashableBlockComponent;
use Nexly\Blocks\Components\LightEmissionBlockComponent;
use Nexly\Blocks\Components\MapColorBlockComponent;
use Nexly\Blocks\Components\MaterialInstancesBlockComponent;
use Nexly\Blocks\Components\MaterialInstancesBlockComponent as MaterialComponent;
use Nexly\Blocks\Components\OnInteractBlockComponent;
use Nexly\Blocks\Components\PlacementFilterBlockComponent;
use Nexly\Blocks\Components\RandomOffsetBlockComponent;
use Nexly\Blocks\Components\SelectionBoxBlockComponent;
use Nexly\Blocks\Components\TransformationBlockComponent;
use Nexly\Blocks\Components\Types\BoxCollision;
use Nexly\Blocks\Components\Types\CullingType;
use Nexly\Blocks\Components\Types\Face;
use Nexly\Blocks\Components\Types\Geometry;
use Nexly\Blocks\Components\Types\Material;
use Nexly\Blocks\Components\Types\MaterialType;
use Nexly\Blocks\Components\Types\NexlyGeometry;
use Nexly\Blocks\Components\Types\PlacementCondition;
use Nexly\Blocks\Components\Types\PlacementFace;
use Nexly\Blocks\Components\Types\RangeOffset;
use Nexly\Blocks\Components\Types\RenderMethod;
use Nexly\Blocks\Components\Types\Target;
use Nexly\Blocks\Components\Types\TintMethod;
use Nexly\Blocks\Mappers\AgeableBlockMapper;
use Nexly\Blocks\Mappers\AnvilBlockMapper;
use Nexly\Blocks\Mappers\BellBlockMapper;
use Nexly\Blocks\Mappers\BrewingStandBlockMapper;
use Nexly\Blocks\Mappers\ButtonBlockMapper;
use Nexly\Blocks\Mappers\CampfireBlockMapper;
use Nexly\Blocks\Mappers\CandleBlockMapper;
use Nexly\Blocks\Mappers\DoorBlockMapper;
use Nexly\Blocks\Mappers\EndRodBlockMapper;
use Nexly\Blocks\Mappers\FarmlandBlockMapper;
use Nexly\Blocks\Mappers\FenceBlockMapper;
use Nexly\Blocks\Mappers\FenceGateBlockMapper;
use Nexly\Blocks\Mappers\GlassPaneBlockMapper;
use Nexly\Blocks\Mappers\HeadBlockMapper;
use Nexly\Blocks\Mappers\LadderBlockMapper;
use Nexly\Blocks\Mappers\LanternBlockMapper;
use Nexly\Blocks\Mappers\LeverBlockMapper;
use Nexly\Blocks\Mappers\PressurePlateBlockMapper;
use Nexly\Blocks\Mappers\RailBlockMapper;
use Nexly\Blocks\Mappers\SimpleSignBlockMapper;
use Nexly\Blocks\Mappers\SlabBlockMapper;
use Nexly\Blocks\Mappers\StairBlockMapper;
use Nexly\Blocks\Mappers\TorchBlockMapper;
use Nexly\Blocks\Mappers\TrapdoorBlockMapper;
use Nexly\Blocks\Mappers\WallBlockMapper;
use Nexly\Blocks\Mappers\WoodBlockMapper;
use Nexly\Blocks\Permutations\Permutation;
use Nexly\Blocks\Redstone\NexlyStonePressurePlate;
use Nexly\Blocks\Redstone\NexlyWoodenPressurePlate;
use Nexly\Blocks\Redstone\PressurePlateSettings;
use Nexly\Blocks\Traits\BlockTrait;
use Nexly\Blocks\Traits\OpeningPowerProperty;
use Nexly\Blocks\Traits\PlacementProperty;
use Nexly\Blocks\Traits\TraitId;
use Nexly\Blocks\Traits\TraitState;
use Nexly\Blocks\Traits\TraitStateId;
use Nexly\Blocks\Traits\TwoBlockPartProperty;
use Nexly\Blocks\Vanilla\HeadBlock;
use Nexly\Blocks\Vanilla\IronDoor;
use Nexly\Blocks\Vanilla\IronTrapdoor;
use Nexly\Blocks\Vanilla\ManualOpening;
use Nexly\Blocks\Vanilla\NexlyFence;
use Nexly\Blocks\Vanilla\NexlyGlassPane;
use Nexly\Helpers\MolangHelper;
use Nexly\Helpers\StringsHelper;
use pocketmine\block\ActivatorRail;
use pocketmine\block\Anvil;
use pocketmine\block\Azalea;
use pocketmine\block\Bell;
use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\BlockTypeTags;
use pocketmine\block\BrewingStand;
use pocketmine\block\Button;
use pocketmine\block\Cactus;
use pocketmine\block\Campfire;
use pocketmine\block\Candle;
use pocketmine\block\Crops;
use pocketmine\block\DetectorRail;
use pocketmine\block\Door;
use pocketmine\block\DoublePlant;
use pocketmine\block\DyedCandle;
use pocketmine\block\EndRod;
use pocketmine\block\Farmland;
use pocketmine\block\Fence;
use pocketmine\block\FenceGate;
use pocketmine\block\FloorSign;
use pocketmine\block\FlowerPot;
use pocketmine\block\Furnace;
use pocketmine\block\Glass;
use pocketmine\block\GlassPane;
use pocketmine\block\GrassPath;
use pocketmine\block\Hopper;
use pocketmine\block\Ladder;
use pocketmine\block\Lantern;
use pocketmine\block\Leaves;
use pocketmine\block\Lever;
use pocketmine\block\NetherWartPlant;
use pocketmine\block\PoweredRail;
use pocketmine\block\PressurePlate;
use pocketmine\block\Rail;
use pocketmine\block\RedstoneTorch;
use pocketmine\block\Sapling;
use pocketmine\block\SimplePressurePlate;
use pocketmine\block\Slab;
use pocketmine\block\Slime;
use pocketmine\block\SoulCampfire;
use pocketmine\block\Stair;
use pocketmine\block\StoneButton;
use pocketmine\block\StonePressurePlate;
use pocketmine\block\Torch;
use pocketmine\block\Trapdoor;
use pocketmine\block\utils\Ageable;
use pocketmine\block\utils\BellAttachmentType;
use pocketmine\block\utils\BrewingStandSlot;
use pocketmine\block\utils\Colored;
use pocketmine\block\utils\CopperMaterial;
use pocketmine\block\utils\CopperOxidation;
use pocketmine\block\utils\DyeColor;
use pocketmine\block\utils\LeverFacing;
use pocketmine\block\utils\WoodMaterial;
use pocketmine\block\utils\WoodType;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\Wall;
use pocketmine\block\WallSign;
use pocketmine\block\WeightedPressurePlate;
use pocketmine\block\Wheat;
use pocketmine\block\Wood;
use pocketmine\block\WoodenButton;
use pocketmine\block\WoodenPressurePlate;
use pocketmine\block\WoodenTrapdoor;
use pocketmine\data\bedrock\block\BlockStateNames as StateNames;
use pocketmine\data\bedrock\block\BlockStateStringValues as StateValues;
use pocketmine\data\bedrock\block\convert\FlattenedIdModel;
use pocketmine\data\bedrock\block\convert\property\BoolFromStringProperty;
use pocketmine\data\bedrock\block\convert\property\BoolProperty;
use pocketmine\data\bedrock\block\convert\property\CommonProperties;
use pocketmine\data\bedrock\block\convert\property\EnumFromRawStateMap;
use pocketmine\data\bedrock\block\convert\property\IntFromRawStateMap;
use pocketmine\data\bedrock\block\convert\property\IntProperty;
use pocketmine\data\bedrock\block\convert\property\Property as StateDescriptor;
use pocketmine\data\bedrock\block\convert\property\ValueFromIntProperty;
use pocketmine\data\bedrock\block\convert\property\ValueFromStringProperty;
use pocketmine\data\bedrock\block\convert\property\ValueMappings;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\types\BlockPosition;
use RuntimeException;
use function array_map;
use function explode;
use function range;
use function str_ends_with;
use function str_starts_with;
use function strtolower;
use function substr;

class BlockCreator
{
	/**
	 * Create permutations for ageable blocks (e.g., wheat, carrots, potatoes, nether_wart_plant).
	 *
	 * @param Crops $block
	 */
	public static function makeAgeable(Builder $builder, Ageable $block) : void
	{
		$geometry = (match(true) {
			$block instanceof NetherWartPlant => NexlyGeometry::NETHER_WART,
			default => NexlyGeometry::CROP
		});

		$builder->addProperty(new IntProperty(
			StateNames::AGE,
			0,
			$block::MAX_AGE,
			static fn (Ageable $state) : int => $state->getAge(),
			static fn (Ageable $state, int $value) => $state->setAge($value)
		));
		$builder->addComponent(new GeometryBlockComponent($geometry));
		if ($block instanceof Wheat) {
			$builder->setItemIcon("nexly_item_seeds_wheat");
		}
		$builder->setMapper(AgeableBlockMapper::class);
	}

	/**
	 * Create permutations for Wood blocks.
	 */
	public static function makeWood(Builder $builder, Wood $block) : void
	{
		[$unstrippedId, $strippedId] = StringsHelper::wood($builder->getStringId());
		$variantId = $builder->getStringId() === $strippedId ? $unstrippedId : $strippedId;
		$builder->mapFlattenedId(FlattenedIdModel::create($block)
			->idComponents([new BoolFromStringProperty("id", $unstrippedId, $strippedId, static fn (Wood $state) : bool => $state->isStripped(), static fn (Wood $state, bool $stripped) => $state->setStripped($stripped))]));
		$material = WoodBlockMapper::materials(explode(":", $variantId, 2)[1]);
		$builder->addPaletteEntry($variantId, asItem: true, componentOverrides: [$material], permutationComponentOverrides: [$material]);
		$builder->addComponent(WoodBlockMapper::materials($builder->getName()));
		$builder->addProperty(CommonProperties::getInstance()->pillarAxis);
		$builder->addComponent(new GeometryBlockComponent());
		$builder->setMapper(WoodBlockMapper::class);
	}

	/**
	 * Create permutations for Leaves blocks.
	 */
	public static function makeLeaves(Builder $builder, Leaves $block) : void
	{
		$builder->addProperty(new BoolProperty(
			StateNames::PERSISTENT_BIT,
			static fn (Leaves $state) : bool => $state->isNoDecay(),
			static fn (Leaves $state, bool $value) => $state->setNoDecay($value)
		));
		$builder->addProperty(new BoolProperty(
			StateNames::UPDATE_BIT,
			static fn (Leaves $state) : bool => $state->isCheckDecay(),
			static fn (Leaves $state, bool $value) => $state->setCheckDecay($value)
		));

		$builder->addComponent(new MaterialComponent([new Material(
			texture: $builder->getName(),
			renderMethod: RenderMethod::ALPHA_TEST,
			tintMethod: TintMethod::from($block) ?? TintMethod::NONE,
			ambientOcclusion: 0.80,
			isotropic: true,
		)]));
	}

	/**
	 * Create permutations for Grass Path blocks.
	 */
	public static function makeGrassPath(Builder $builder, GrassPath $block) : void
	{
		$materials = [
			new Material(
				texture: $builder->getName() . "_top",
				target: Target::UP,
				renderMethod: RenderMethod::ALPHA_TEST_SINGLE_SIDED
			),
			new Material(
				texture: $builder->getName() . "_bottom",
				target: Target::DOWN,
				renderMethod: RenderMethod::ALPHA_TEST_SINGLE_SIDED
			),
			new Material(
				texture: $builder->getName() . "_side",
				target: Target::ALL,
				renderMethod: RenderMethod::ALPHA_TEST_SINGLE_SIDED
			)
		];

		$builder->addComponent(new GeometryBlockComponent(NexlyGeometry::FARMLAND));
		$builder->addComponent(new MaterialComponent($materials));
		$builder->addComponent(new SelectionBoxBlockComponent(true, [BoxCollision::FARMLAND()]));
		$builder->addComponent(new CollisionBoxBlockComponent(true, [BoxCollision::FARMLAND()]));
	}

	/**
	 * Create permutations for Sapling blocks.
	 */
	public static function makeSapling(Builder $builder, Sapling $block) : void
	{
		$materials = [new Material($builder->getName(), renderMethod: RenderMethod::ALPHA_TEST_SINGLE_SIDED, ambientOcclusion: 0.0, faceDimming: false)];

		$builder->addProperty(new BoolProperty(
			StateNames::AGE_BIT,
			static fn (Sapling $state) : bool => $state->isReady(),
			static fn (Sapling $state, bool $value) => $state->setReady($value)
		));
		$builder->setItemIcon($builder->getName());
		$builder->addComponent(new GeometryBlockComponent(Geometry::CROSS));
		$builder->addComponent(new MaterialComponent($materials));
		$builder->addComponent(new FlowerPottableBlockComponent());
		$builder->addComponent(new EmbeddedVisualBlockComponent(new GeometryBlockComponent(Geometry::CROSS), new MaterialComponent($materials)));
	}

	/**
	 * Create permutations for stair blocks (e.g., stone stairs, wooden stairs).
	 */
	public static function makeStair(Builder $builder, Stair $block) : void
	{
		/** @var MaterialComponent $material */
		$material = $builder->getComponent(BlockComponentIds::MATERIAL_INSTANCES);

		$builder->addTrait(new BlockTrait(TraitId::PLACEMENT_DIRECTION, new TraitState(TraitStateId::CORNER_AND_CARDINAL_DIRECTION)));
		$builder->addProperty(new PlacementProperty(StateNames::MC_CARDINAL_DIRECTION));
		self::addVerticalHalf($builder);
		self::addStateProperties($builder, CommonProperties::getInstance()->stairProperties, [StateNames::MC_CORNER]);

		$ud = MolangHelper::stateEquals(StateNames::MC_VERTICAL_HALF, "top");

		$notOuterRight = MolangHelper::stateNotEquals(StateNames::MC_CORNER, StateValues::MC_CORNER_OUTER_RIGHT);
		$notOuterLeft = MolangHelper::stateNotEquals(StateNames::MC_CORNER, StateValues::MC_CORNER_OUTER_LEFT);
		$isInnerLeft = MolangHelper::stateEquals(StateNames::MC_CORNER, StateValues::MC_CORNER_INNER_LEFT);
		$isInnerRight = MolangHelper::stateEquals(StateNames::MC_CORNER, StateValues::MC_CORNER_INNER_RIGHT);

		$geometryComponent = (new GeometryBlockComponent(NexlyGeometry::STAIR))
			->add("base", true)
			->add("top_nw", MolangHelper::ternary($ud, $notOuterRight, $notOuterLeft))
			->add("top_ne", MolangHelper::ternary($ud, $notOuterLeft, $notOuterRight))
			->add("top_sw", MolangHelper::ternary($ud, $isInnerLeft, $isInnerRight))
			->add("top_se", MolangHelper::ternary($ud, $isInnerRight, $isInnerLeft));

		$builder->addComponent($geometryComponent);
		$builder->addComponent(new ItemVisualBlockComponent($geometryComponent, $material));

		$builder->setMapper(StairBlockMapper::class);
	}

	/**
	 * Create permutations for slab blocks (e.g., stone slab, wooden slab).
	 */
	public static function makeSlab(Builder $builder, Slab $block) : void
	{
		/** @var MaterialComponent $material */
		$material = $builder->getComponent(BlockComponentIds::MATERIAL_INSTANCES);

		self::addVerticalHalf($builder);
		$builder->addProperty(new PlacementProperty(PlacementProperty::DOUBLE));

		$builder->addComponent(new GeometryBlockComponent(NexlyGeometry::SLAB));
		$builder->addComponent(new ItemVisualBlockComponent(new GeometryBlockComponent(NexlyGeometry::SLAB . "_carried"), $material));

		$builder->setMapper(SlabBlockMapper::class);
	}

	/**
	 * Create permutations for door blocks.
	 */
	public static function makeDoor(Builder $builder, Door $block) : void
	{
		$builder->addTrait(new BlockTrait(
			TraitId::PLACEMENT_DIRECTION,
			new TraitState(TraitStateId::CARDINAL_DIRECTION),
			rotationOffset: 270.0 // Counter-clockwise from north to east in the door state.
		));
		self::addTwoBlockTrait($builder);
		foreach (CommonProperties::getInstance()->doorProperties as $property) {
			if ($property->getName() !== StateNames::UPPER_BLOCK_BIT) {
				$builder->addProperty($property);
			}
		}

		$builder->setMaterial($block instanceof WoodMaterial ? MaterialType::Wood : MaterialType::Metal);
		if ($block instanceof ManualOpening) {
			$builder->addProperty(new OpeningPowerProperty());
		}
		if ($block instanceof IronDoor) {
			$builder->removeComponent(BlockComponentIds::ON_INTERACT);
		} else {
			$builder->addComponent(new OnInteractBlockComponent());
		}
		$builder->addComponent(DoorBlockMapper::materials(DoorBlockMapper::icon($block)));
		$builder->addComponent(DoorBlockMapper::geometry(false));
		$builder->setItemIcon("nexly_item_" . DoorBlockMapper::icon($block));
		if ($block instanceof CopperMaterial) {
			foreach (self::copperVariants($builder, $block) as $id => $prefix) {
				$icon = $prefix . "copper_door";
				$builder->addPaletteEntry($id, asItem: true, componentOverrides: [DoorBlockMapper::materials($icon)]);
				$builder->setItemIcon("nexly_item_" . $icon, $id);
			}
		}
		$builder->setMapper(DoorBlockMapper::class);
	}

	/**
	 * Create permutations for fence blocks.
	 */
	public static function makeFence(Builder $builder, Fence $block) : void
	{
		if (!$block instanceof NexlyFence) {
			throw new RuntimeException("Fence blocks must extend " . NexlyFence::class . " to be registered.");
		}

		/** @var MaterialComponent $material */
		$material = $builder->getComponent(BlockComponentIds::MATERIAL_INSTANCES);

		$builder->addTrait(new BlockTrait(TraitId::CONNECTION, new TraitState(TraitStateId::CARDINAL_CONNECTIONS)));
		self::addStateProperties($builder, CommonProperties::getInstance()->horizontalConnectionProperties, [
			StateNames::MC_CONNECTION_NORTH,
			StateNames::MC_CONNECTION_SOUTH,
			StateNames::MC_CONNECTION_WEST,
			StateNames::MC_CONNECTION_EAST
		]);

		$builder->addComponent(new ItemVisualBlockComponent(new GeometryBlockComponent(NexlyGeometry::FENCE . "_carried"), $material));
		$builder->addComponent(
			(new GeometryBlockComponent(identifier: NexlyGeometry::FENCE, cullingType: CullingType::FENCE))
				->add("north_rails", MolangHelper::stateEquals(StateNames::MC_CONNECTION_NORTH, true))
				->add("south_rails", MolangHelper::stateEquals(StateNames::MC_CONNECTION_SOUTH, true))
				->add("west_rails", MolangHelper::stateEquals(StateNames::MC_CONNECTION_WEST, true))
				->add("east_rails", MolangHelper::stateEquals(StateNames::MC_CONNECTION_EAST, true))
		);
		$builder->addComponent(new LeashableBlockComponent(new Vector3(0, 12, 0)));

		$builder->setMapper(FenceBlockMapper::class);
	}

	/**
	 * Create permutations for fence gate blocks.
	 */
	public static function makeFenceGate(Builder $builder, FenceGate $block) : void
	{
		/** @var MaterialComponent $material */
		$material = $builder->getComponent(BlockComponentIds::MATERIAL_INSTANCES);

		self::addStateProperties($builder, CommonProperties::getInstance()->fenceGateProperties, [
			StateNames::MC_CARDINAL_DIRECTION,
			StateNames::IN_WALL_BIT,
			StateNames::OPEN_BIT
		]);

		$builder->addComponent(new OnInteractBlockComponent());
		$builder->addComponent(new ItemVisualBlockComponent(new GeometryBlockComponent(NexlyGeometry::FENCE_GATE . "_carried"), $material));
		$builder->addComponent(
			(new GeometryBlockComponent(NexlyGeometry::FENCE_GATE))
				->add("open_doors", MolangHelper::stateEquals(StateNames::OPEN_BIT, true))
				->add("closed_doors", MolangHelper::stateEquals(StateNames::OPEN_BIT, false))
		);

		$builder->setMapper(FenceGateBlockMapper::class);
	}

	/**
	 * Create permutations for wall blocks.
	 */
	public static function makeWall(Builder $builder, Wall $block) : void
	{
		/** @var MaterialComponent $material */
		$material = $builder->getComponent(BlockComponentIds::MATERIAL_INSTANCES);

		self::addStateProperties($builder, CommonProperties::getInstance()->wallProperties, [
			StateNames::WALL_POST_BIT,
			StateNames::WALL_CONNECTION_TYPE_NORTH,
			StateNames::WALL_CONNECTION_TYPE_SOUTH,
			StateNames::WALL_CONNECTION_TYPE_WEST,
			StateNames::WALL_CONNECTION_TYPE_EAST
		]);

		$none = StateValues::WALL_CONNECTION_TYPE_NORTH_NONE;

		$isN = MolangHelper::stateEquals(StateNames::WALL_CONNECTION_TYPE_NORTH, $none);
		$isS = MolangHelper::stateEquals(StateNames::WALL_CONNECTION_TYPE_SOUTH, $none);
		$isW = MolangHelper::stateEquals(StateNames::WALL_CONNECTION_TYPE_WEST, $none);
		$isE = MolangHelper::stateEquals(StateNames::WALL_CONNECTION_TYPE_EAST, $none);

		$builder->addComponent(new ItemVisualBlockComponent(new GeometryBlockComponent(NexlyGeometry::WALL . "_render"), $material));
		$geometry = new GeometryBlockComponent(NexlyGeometry::WALL);
		$connected = [];
		$tall = [];
		foreach (["n" => StateNames::WALL_CONNECTION_TYPE_NORTH, "s" => StateNames::WALL_CONNECTION_TYPE_SOUTH,
			"w" => StateNames::WALL_CONNECTION_TYPE_WEST, "e" => StateNames::WALL_CONNECTION_TYPE_EAST] as $bone => $property) {
			$connected[$bone] = MolangHelper::stateNotEquals($property, $none);
			$tall[$bone] = MolangHelper::stateEquals($property, StateValues::WALL_CONNECTION_TYPE_NORTH_TALL);
			$geometry->add($bone, MolangHelper::stateEquals($property, StateValues::WALL_CONNECTION_TYPE_NORTH_SHORT))
				->add($bone . "_tall", $tall[$bone]);
		}
		$isNS = MolangHelper::and($connected["n"], $connected["s"], $isW, $isE);
		$isWE = MolangHelper::and($isN, $isS, $connected["w"], $connected["e"]);
		$mid = MolangHelper::or(MolangHelper::stateEquals(StateNames::WALL_POST_BIT, true), MolangHelper::not(MolangHelper::or($isNS, $isWE)));
		$geometry->add("mid", $mid);
		foreach (["ns" => $isNS, "we" => $isWE] as $axis => $straight) {
			$high = MolangHelper::or($tall[$axis[0]], $tall[$axis[1]]);
			$visible = MolangHelper::and($straight, MolangHelper::not($mid));
			$geometry->add($axis, MolangHelper::and($visible, MolangHelper::not($high)))
				->add($axis . "_tall", MolangHelper::and($visible, $high));
		}
		$builder->addComponent($geometry);
		$builder->addComponent(new LeashableBlockComponent(new Vector3(0, 12, 0)));

		$builder->setMapper(WallBlockMapper::class);
	}

	/**
	 * Create permutations for trapdoor blocks.
	 */
	public static function makeTrapdoor(Builder $builder, Trapdoor $block) : void
	{
		$texture = $block instanceof WoodenTrapdoor
			? self::getWoodTexture($block, trapdoor: true)
			: ($block instanceof CopperMaterial ? "copper_trapdoor" : "iron_trapdoor");
		$material = new MaterialComponent([new Material($texture, renderMethod: RenderMethod::ALPHA_TEST)]);
		$builder->addComponent($material);

		$builder->addTrait(new BlockTrait(TraitId::PLACEMENT_DIRECTION, new TraitState(TraitStateId::CARDINAL_DIRECTION), rotationOffset: 180.0));
		$builder->addProperty(new PlacementProperty(StateNames::MC_CARDINAL_DIRECTION));
		self::addVerticalHalf($builder);
		self::addStateProperties($builder, CommonProperties::getInstance()->trapdoorProperties, [StateNames::OPEN_BIT]);

		if ($block instanceof ManualOpening) {
			$builder->addProperty(new OpeningPowerProperty());
		}
		if ($block instanceof IronTrapdoor) {
			$builder->removeComponent(BlockComponentIds::ON_INTERACT);
		} else {
			$builder->addComponent(new OnInteractBlockComponent());
		}

		$builder->addComponent($geometryComponent = (new GeometryBlockComponent(identifier: NexlyGeometry::TRAPDOOR, cullingType: CullingType::TRAPDOOR)));
		$builder->addComponent(new ItemVisualBlockComponent($geometryComponent, $material));

		$box = new BoxCollision(new Vector3(-8, 0, -8), new Vector3(16, 2.92, 16));
		$builder->addComponent(new CollisionBoxBlockComponent(true, [$box]));
		$builder->addComponent(new SelectionBoxBlockComponent(true, [$box]));

		if ($block instanceof CopperMaterial) {
			foreach (self::copperVariants($builder, $block) as $id => $prefix) {
				$variant = new MaterialComponent([new Material($prefix . "copper_trapdoor", renderMethod: RenderMethod::ALPHA_TEST)]);
				$builder->addPaletteEntry($id, asItem: true, componentOverrides: [$variant, new ItemVisualBlockComponent($geometryComponent, $variant)]);
			}
		}
		$builder->setMapper(TrapdoorBlockMapper::class);
	}

	/**
	 * Create permutations for hopper blocks.
	 */
	public static function makeHopper(Builder $builder, Hopper $block) : void
	{
		$builder->addProperty(new ValueFromIntProperty(
			StateNames::FACING_DIRECTION,
			ValueMappings::getInstance()->facingExceptUp,
			static fn (Hopper $state) : int => $state->getFacing(),
			static fn (Hopper $state, int $value) => $state->setFacing($value)
		));
		$builder->addProperty(new BoolProperty(
			StateNames::TOGGLE_BIT,
			static fn (Hopper $state) : bool => $state->isPowered(),
			static fn (Hopper $state, bool $value) => $state->setPowered($value)
		));

		$builder->addComponent(
			$geometry = (new GeometryBlockComponent(NexlyGeometry::HOPPER))
				->add("ground", MolangHelper::stateEquals(StateNames::FACING_DIRECTION, Facing::DOWN))
				->add("north", MolangHelper::stateEquals(StateNames::FACING_DIRECTION, Facing::NORTH))
				->add("south", MolangHelper::stateEquals(StateNames::FACING_DIRECTION, Facing::SOUTH))
				->add("west", MolangHelper::stateEquals(StateNames::FACING_DIRECTION, Facing::WEST))
				->add("east", MolangHelper::stateEquals(StateNames::FACING_DIRECTION, Facing::EAST))
		);

		$builder->addComponent($material = new MaterialComponent([
			new Material("hopper_top", target: Target::UP, renderMethod: RenderMethod::ALPHA_TEST_SINGLE_SIDED),
			new Material("hopper_inside", target: Target::DOWN, renderMethod: RenderMethod::ALPHA_TEST),
			new Material("hopper_outside", target: Target::NORTH, renderMethod: RenderMethod::ALPHA_TEST),
			new Material("hopper_outside", target: Target::SOUTH, renderMethod: RenderMethod::ALPHA_TEST),
			new Material("hopper_outside", target: Target::WEST, renderMethod: RenderMethod::ALPHA_TEST),
			new Material("hopper_outside", target: Target::EAST, renderMethod: RenderMethod::ALPHA_TEST)
		]));
		$builder->addComponent(new ItemVisualBlockComponent(
			(new GeometryBlockComponent(NexlyGeometry::HOPPER))
				->add("ground", true)
				->add("north", false)
				->add("south", false)
				->add("west", false)
				->add("east", false),
			$material
		));
	}

	/**
	 * Create permutations for furnace blocks.
	 */
	public static function makeFurnace(Builder $builder, Furnace $block) : void
	{
		[$unlitId, $litId] = StringsHelper::furnace($builder->getStringId());
		$variantId = $builder->getStringId() === $litId ? $unlitId : $litId;
		$variantIsLit = $variantId === $litId;

		$builder->mapFlattenedId(FlattenedIdModel::create($block)
			->idComponents([new BoolFromStringProperty("id", $unlitId, $litId, static fn (Furnace $state) : bool => $state->isLit(), static fn (Furnace $state, bool $lit) => $state->setLit($lit))]));
		$name = explode(":", $unlitId, 2)[1];
		$materials = static fn (bool $lit) => new MaterialComponent([
			new Material($name . "_side"),
			new Material($name . "_top", target: Target::UP),
			new Material($name . "_top", target: Target::DOWN),
			new Material($name . ($lit ? "_front_on" : "_front_off"), target: Target::NORTH)
		]);
		$builder->addPaletteEntry($variantId, componentOverrides: [
			new LightEmissionBlockComponent($variantIsLit ? 13 : 0),
			$materials($variantIsLit)
		]);
		$builder->addComponent($materials(!$variantIsLit));
		$builder->addComponent(new LightEmissionBlockComponent($variantIsLit ? 0 : 13));
		$builder->addComponent(new GeometryBlockComponent());
		$builder->addProperty(CommonProperties::getInstance()->horizontalFacingCardinal);
		$builder->addTrait(new BlockTrait(TraitId::PLACEMENT_DIRECTION, new TraitState(TraitStateId::CARDINAL_DIRECTION), rotationOffset: 180.0));
		foreach (["north" => 0, "west" => 90, "south" => 180, "east" => 270] as $face => $rotation) {
			$builder->addPermutation(Permutation::create(MolangHelper::stateEquals(StateNames::MC_CARDINAL_DIRECTION, $face))
				->addComponent(new TransformationBlockComponent(rotation: new Vector3(0, $rotation, 0))));
		}
	}

	/**
	 * Create permutations for head blocks (e.g., skeleton skull, zombie head).
	 */
	public static function makeHead(Builder $builder, HeadBlock $block) : void
	{
		$rotations = range($block::MIN_ROTATION, $block::MAX_ROTATION);

		$builder->addProperty(new ValueFromIntProperty(
			StateNames::FACING_DIRECTION,
			ValueMappings::getInstance()->facingExceptDown,
			static fn (HeadBlock $state) : int => $state->getFacing(),
			static fn (HeadBlock $state, int $value) => $state->setFacing($value)
		));
		$builder->addProperty(new IntProperty(
			StateNames::ROTATION,
			HeadBlock::MIN_ROTATION,
			HeadBlock::MAX_ROTATION,
			static fn (HeadBlock $state) : int => $state->getRotation(),
			static fn (HeadBlock $state, int $value) => $state->setRotation($value)
		));

		$geometryComponent = new GeometryBlockComponent(identifier: $block->usesSkinTexture() ? NexlyGeometry::SKIN_HEAD : NexlyGeometry::HEAD_BLOCK);
		foreach ($rotations as $rot) {
			$geometryComponent->add("bone_$rot", MolangHelper::stateEquals(StateNames::ROTATION, $rot));
		}
		$builder->addComponent($geometryComponent);
		$builder->addComponent($material = new MaterialComponent([new Material($block->getTexture(), renderMethod: RenderMethod::BLEND)]));
		$builder->addComponent(new ItemVisualBlockComponent($geometryComponent, $material));

		$builder->setMapper(HeadBlockMapper::class);
	}

	/**
	 * Create permutations for ladder blocks.
	 */
	public static function makeLadder(Builder $builder, Ladder $block) : void
	{
		$builder->addProperty(CommonProperties::getInstance()->horizontalFacingClassic);

		$builder->addComponent(new GeometryBlockComponent(NexlyGeometry::LADDER));
		$builder->setItemIcon($builder->getName());

		$builder->setMapper(LadderBlockMapper::class);
	}

	/**
	 * Create permutations for farmland blocks.
	 */
	public static function makeFarmland(Builder $builder, Farmland $block) : void
	{
		$builder->addProperty(new IntProperty(
			StateNames::MOISTURIZED_AMOUNT,
			0,
			Farmland::MAX_WETNESS,
			static fn (Farmland $state) : int => $state->getWetness(),
			static fn (Farmland $state, int $value) => $state->setWetness($value)
		));

		$builder->addComponent(new MaterialComponent([
			new Material(
				texture: $builder->getName() . "_side",
				target: Target::ALL,
				renderMethod: RenderMethod::ALPHA_TEST_SINGLE_SIDED
			)
		]));

		$builder->addComponent(new GeometryBlockComponent(NexlyGeometry::FARMLAND));
		$builder->addComponent(new SelectionBoxBlockComponent(true, [BoxCollision::FARMLAND()]));
		$builder->addComponent(new CollisionBoxBlockComponent(true, [BoxCollision::FARMLAND()]));
		$builder->addComponent(new OnInteractBlockComponent());

		$builder->setMapper(FarmlandBlockMapper::class);
	}

	public static function makeAzalea(Builder $builder, Azalea $block) : void
	{
		// Both vanilla variants use the same crossed stem. Only the canopy changes.
		$flowering = $block->getName() === VanillaBlocks::FLOWERING_AZALEA()->getName()
			|| str_ends_with($builder->getName(), "flowering_azalea");
		$leaves = $flowering ? "flowering_azalea" : "azalea";
		$geometry = new GeometryBlockComponent(NexlyGeometry::AZALEA);
		$materials = new MaterialComponent([
			new Material($builder->getName(), renderMethod: RenderMethod::ALPHA_TEST, faceDimming: false),
			new Material($leaves . "_side", "canopy", RenderMethod::ALPHA_TEST),
			new Material($leaves . "_top", "top", RenderMethod::ALPHA_TEST)
		]);
		$builder->addComponent($geometry);
		$builder->addComponent($materials);
		$builder->addComponent(new ItemVisualBlockComponent($geometry, $materials));
		$builder->addComponent(new CollisionBoxBlockComponent(true, [
			new BoxCollision(new Vector3(-2, 0, -2), new Vector3(4, 8, 4)),
			new BoxCollision(new Vector3(-8, 8, -8), new Vector3(16, 8, 16))
		]));
		$builder->addComponent(new SelectionBoxBlockComponent(true));
		if ($block->hasTypeTag(BlockTypeTags::POTTABLE_PLANTS)) {
			$builder->addComponent(new FlowerPottableBlockComponent());
			$pot = "potted_" . $leaves . "_bush";
			$builder->addComponent(new EmbeddedVisualBlockComponent(
				new GeometryBlockComponent(NexlyGeometry::AZALEA . "_potted"),
				new MaterialComponent([
					new Material($pot . "_plant", renderMethod: RenderMethod::ALPHA_TEST, faceDimming: false),
					new Material($pot . "_side", "canopy", RenderMethod::ALPHA_TEST),
					new Material($pot . "_top", "top", RenderMethod::ALPHA_TEST)
				])
			));
		}
	}

	/**
	 * Applies the shared Bedrock plant visual without granting potability to every plant by assumption.
	 */
	public static function makeCrossPlant(Builder $builder, Block $block) : void
	{
		$materials = [new Material($builder->getName(), renderMethod: RenderMethod::ALPHA_TEST_SINGLE_SIDED, ambientOcclusion: 0.0, faceDimming: false)];
		$geometry = new GeometryBlockComponent(Geometry::CROSS);
		$builder->setItemIcon($builder->getName());

		$builder->addComponent(new SelectionBoxBlockComponent(true, [BoxCollision::FLOWER()]));
		$builder->addComponent($geometry);
		$builder->addComponent(new MaterialComponent($materials));
		$builder->addComponent(new EmbeddedVisualBlockComponent($geometry, new MaterialComponent($materials)));

		if ($block->hasTypeTag(BlockTypeTags::POTTABLE_PLANTS)) {
			$builder->addComponent(new FlowerPottableBlockComponent());
		}

		if (!$block instanceof DoublePlant) {
			$builder->addComponent(new RandomOffsetBlockComponent(new BlockPosition(0, 0, 0), new RangeOffset(new Vector3(-4, 1, -4), new Vector3(4, 0, 4))));
		}
	}

	public static function makeTorch(Builder $builder, Torch $block) : void
	{
		$builder->addComponent(new PlacementFilterBlockComponent([
			new PlacementCondition([PlacementFace::UP, PlacementFace::SIDE])
		]));
		if ($block instanceof RedstoneTorch) {
			[$namespace, $path] = explode(":", $builder->getStringId(), 2);
			$path = str_starts_with($path, "unlit_") ? substr($path, 6) : $path;
			$litId = $namespace . ":" . $path;
			$unlitId = $namespace . ":unlit_" . $path;
			$builder->mapFlattenedId(FlattenedIdModel::create($block)
				->idComponents([
					$namespace . ":",
					new BoolFromStringProperty("lit", "unlit_", "", static fn (RedstoneTorch $state) : bool => $state->isLit(), static fn (RedstoneTorch $state, bool $lit) => $state->setLit($lit)),
					$path
				])
				->properties([CommonProperties::getInstance()->torchFacing]));
			$lit = $litId === $builder->getStringId();
			$texture = $lit ? "redstone_torch_on" : "redstone_torch_off";
			$builder->addPaletteEntry($lit ? $unlitId : $litId, componentOverrides: [
				new LightEmissionBlockComponent($lit ? 0 : 7),
				new MaterialComponent([new Material($lit ? "redstone_torch_off" : "redstone_torch_on", renderMethod: RenderMethod::ALPHA_TEST)])
			]);
			$builder->addComponent(new LightEmissionBlockComponent($lit ? 7 : 0));
		} else {
			$builder->addProperty(CommonProperties::getInstance()->torchFacing);
			$texture = match ($block->getName()) {
				"Soul Torch" => "soul_torch",
				"Copper Torch" => "copper_torch",
				default => "torch_on"
			};
		}
		$builder->addComponent(new GeometryBlockComponent(TorchBlockMapper::FLOOR_GEOMETRY));
		$builder->addComponent(new MaterialComponent([new Material($texture, renderMethod: RenderMethod::ALPHA_TEST)]));
		$builder->setItemIcon($texture);
		$builder->setMapper(TorchBlockMapper::class);
	}

	public static function makeEndRod(Builder $builder, EndRod $block) : void
	{
		$builder->addProperty(new ValueFromIntProperty(
			StateNames::FACING_DIRECTION,
			ValueMappings::getInstance()->facingEndRod,
			static fn (EndRod $state) : int => $state->getFacing(),
			static fn (EndRod $state, int $value) => $state->setFacing($value)
		));
		$builder->addComponent($geometry = new GeometryBlockComponent(NexlyGeometry::END_ROD));
		$material = new MaterialComponent([new Material("end_rod", target: "end_rod", renderMethod: RenderMethod::ALPHA_TEST)]);
		$builder->addComponent($material);
		$builder->addComponent(new ItemVisualBlockComponent($geometry, $material));
		$builder->addComponent(new LightEmissionBlockComponent(14));
		$builder->setMapper(EndRodBlockMapper::class);
	}

	public static function makeButton(Builder $builder, Button $block) : void
	{
		$texture = $block instanceof WoodenButton ? self::getWoodTexture($block) : ($block instanceof StoneButton ? "stone" : $builder->getName());
		$builder->addComponent($material = new MaterialComponent([new Material($texture)]));
		$builder->addComponent($geometry = new GeometryBlockComponent(Geometry::BUTTON));
		$builder->addComponent(new ItemVisualBlockComponent($geometry, $material));
		self::addStateProperties($builder, CommonProperties::getInstance()->buttonProperties, [
			StateNames::FACING_DIRECTION,
			StateNames::BUTTON_PRESSED_BIT
		]);
		$builder->setMapper(ButtonBlockMapper::class);
	}

	public static function makePressurePlate(Builder $builder, PressurePlate $block) : void
	{
		$texture = match (true) {
			$block instanceof WoodenPressurePlate => $block->getWoodType() === WoodType::OAK ? "planks" : strtolower($block->getWoodType()->name) . "_planks",
			$block instanceof StonePressurePlate => $block->getTypeId() === BlockTypeIds::POLISHED_BLACKSTONE_PRESSURE_PLATE
				|| $block->getName() === "Polished Blackstone Pressure Plate" || str_ends_with($builder->getName(), "polished_blackstone_pressure_plate")
				? "polished_blackstone" : "stone",
			$block instanceof WeightedPressurePlate => PressurePlateSettings::factor($block) === 1.0 ? "gold_block" : "iron_block",
			default => $builder->getName(),
		};
		$builder->addComponent($material = new MaterialComponent([new Material($texture)]));
		$builder->addComponent($geometry = new GeometryBlockComponent(Geometry::PRESSURE_PLATE_UP));
		$builder->addComponent(new ItemVisualBlockComponent($geometry, $material));
		$descriptor = match (true) {
			$block instanceof NexlyStonePressurePlate, $block instanceof NexlyWoodenPressurePlate => new IntProperty(
				StateNames::REDSTONE_SIGNAL, 0, 15,
				static fn (NexlyStonePressurePlate|NexlyWoodenPressurePlate $state) : int => $state->getStoredSignal(),
				static fn (NexlyStonePressurePlate|NexlyWoodenPressurePlate $state, int $value) => $state->setStoredSignal($value)
			),
			$block instanceof SimplePressurePlate => CommonProperties::getInstance()->simplePressurePlateProperties[0],
			$block instanceof WeightedPressurePlate => CommonProperties::getInstance()->analogRedstoneSignal,
			default => throw new RuntimeException("Unsupported PocketMine pressure plate type " . $block::class . "."),
		};
		if ($block instanceof SimplePressurePlate) {
			// Keep the full Bedrock palette even for custom subclasses that only store a bit.
			$builder->addPaletteState(StateNames::REDSTONE_SIGNAL, range(0, 15));
		}
		$builder->addProperty($descriptor);
		$builder->setMapper(PressurePlateBlockMapper::class);
	}

	private static function addSignMaterial(Builder $builder, WoodType $wood) : void
	{
		$name = $wood === WoodType::DARK_OAK ? "darkoak" : strtolower($wood->name);
		$texture = match ($name) {
			"oak" => "sign",
			"cherry", "pale_oak", "poplar" => $name . "_planks",
			default => $name . "_sign"
		};
		$icon = match ($name) {
			"oak" => "sign",
			"spruce", "birch", "jungle", "acacia", "darkoak" => "sign_" . $name,
			"warped", "crimson" => $name . "_sign_item",
			default => $name . "_sign"
		};
		$builder->addComponent(new MaterialComponent([new Material($texture)]));
		$builder->setItemIcon("nexly_item_" . $icon);
	}

	public static function makeFloorSign(Builder $builder, FloorSign $block) : void
	{
		$builder->addProperty(CommonProperties::getInstance()->floorSignLikeRotation);
		$builder->addComponent(SimpleSignBlockMapper::floorGeometry());
		self::addSignMaterial($builder, $block->getWoodType());
		$builder->setMapper(SimpleSignBlockMapper::class);
	}

	public static function makeWallSign(Builder $builder, WallSign $block) : void
	{
		$builder->addProperty(CommonProperties::getInstance()->horizontalFacingClassic);
		$builder->addComponent(new GeometryBlockComponent(SimpleSignBlockMapper::WALL_GEOMETRY));
		self::addSignMaterial($builder, $block->getWoodType());
		$builder->setMapper(SimpleSignBlockMapper::class);
	}

	public static function makeCandle(Builder $builder, Candle $block) : void
	{
		$builder->addProperty(new IntProperty(
			StateNames::CANDLES,
			0,
			3,
			static fn (Candle $state) : int => $state->getCount(),
			static fn (Candle $state, int $value) => $state->setCount($value),
			offset: 1
		));
		$builder->addProperty(CommonProperties::getInstance()->lit);
		$builder->addComponent(new GeometryBlockComponent(NexlyGeometry::CANDLE));
		$texture = $block instanceof DyedCandle ? strtolower($block->getColor()->name) . "_candle" : "candle";
		$builder->addComponent(new MaterialComponent([
			new Material($texture, target: "candle", renderMethod: RenderMethod::ALPHA_TEST),
			new Material("nexly_" . $texture . "_lit", target: "lit", renderMethod: RenderMethod::ALPHA_TEST)
		]));
		$builder->setItemIcon("nexly_item_" . $texture);
		if ($block instanceof DyedCandle) {
			self::makeSimpleColored($builder, $block);
		}
		$builder->setMapper(CandleBlockMapper::class);
	}

	public static function makeBell(Builder $builder, Bell $block) : void
	{
		$builder->addProperty(BoolProperty::unused(StateNames::TOGGLE_BIT, false));
		$builder->addProperty(new ValueFromStringProperty(
			StateNames::ATTACHMENT,
			ValueMappings::getInstance()->bellAttachmentType,
			static fn (Bell $state) : BellAttachmentType => $state->getAttachmentType(),
			static fn (Bell $state, BellAttachmentType $value) => $state->setAttachmentType($value)
		));
		$builder->addProperty(CommonProperties::getInstance()->horizontalFacingCardinal);
		$builder->addComponent(new GeometryBlockComponent(NexlyGeometry::BELL));
		$builder->addComponent(new MaterialComponent([
			new Material("bell_bottom", target: "bell_bottom"),
			new Material("bell_top", target: "bell_top"),
			new Material("bell_side", target: "bell_side"),
			new Material("bell_stone", target: "bell_stone"),
			new Material("dark_oak_planks", target: "bell_wood")
		]));
		$builder->setItemIcon("nexly_item_bell");
		// Bell::onInteract() needs a player to ring, so the generic probe cannot detect it.
		$builder->addComponent(new OnInteractBlockComponent());
		$builder->setMapper(BellBlockMapper::class);
	}

	public static function makeCampfire(Builder $builder, Campfire $block) : void
	{
		self::addStateProperties($builder, CommonProperties::getInstance()->campfireProperties, [
			StateNames::MC_CARDINAL_DIRECTION,
			StateNames::EXTINGUISHED
		]);
		$builder->addComponent(new GeometryBlockComponent(NexlyGeometry::CAMPFIRE));
		$logTexture = "campfire_log";
		$fireTexture = $block instanceof SoulCampfire ? "soul_campfire_fire" : "campfire_fire";
		$material = new MaterialComponent([
			new Material($logTexture, target: "logs", renderMethod: RenderMethod::ALPHA_TEST),
			new Material($fireTexture, target: "fire", renderMethod: RenderMethod::ALPHA_TEST)
		]);
		$builder->addComponent($material);
		$builder->setItemIcon($block instanceof SoulCampfire ? "nexly_item_soul_campfire" : "nexly_item_campfire");
		$builder->setMapper(CampfireBlockMapper::class);
	}

	public static function makeFlowerPot(Builder $builder, FlowerPot $block) : void
	{
		// The plant is stored in PocketMine's FlowerPot tile, not in this block's state bitfield.
		$builder->addProperty(BoolProperty::unused(StateNames::UPDATE_BIT, false));
		$builder->addComponent(new GeometryBlockComponent(NexlyGeometry::FLOWER_POT));
		$builder->addComponent(new MaterialComponent([new Material("flower_pot", renderMethod: RenderMethod::ALPHA_TEST)]));
		$builder->setItemIcon("nexly_item_flower_pot");
	}

	public static function makeBrewingStand(Builder $builder, BrewingStand $block) : void
	{
		$stateNames = [
			[BrewingStandSlot::EAST, StateNames::BREWING_STAND_SLOT_A_BIT],
			[BrewingStandSlot::SOUTHWEST, StateNames::BREWING_STAND_SLOT_B_BIT],
			[BrewingStandSlot::NORTHWEST, StateNames::BREWING_STAND_SLOT_C_BIT],
		];
		foreach ($stateNames as [$slot, $name]) {
			$builder->addProperty(new BoolProperty(
				$name,
				static fn (BrewingStand $state) : bool => $state->hasSlot($slot),
				static fn (BrewingStand $state, bool $present) => $state->setSlot($slot, $present)
			));
		}
		$geometry = new GeometryBlockComponent(NexlyGeometry::BREWING_STAND);
		$builder->addComponent($geometry);
		$material = new MaterialComponent([
			new Material("brewing_stand_base", target: "base", renderMethod: RenderMethod::ALPHA_TEST),
			new Material("brewing_stand", target: "post", renderMethod: RenderMethod::ALPHA_TEST),
			new Material("brewing_stand", target: "bottle", renderMethod: RenderMethod::ALPHA_TEST)
		]);
		$builder->addComponent($material);
		$builder->setItemIcon("nexly_item_brewing_stand");
		$builder->setMapper(BrewingStandBlockMapper::class);
	}

	public static function makeAnvil(Builder $builder, Anvil $block) : void
	{
		[$undamagedId, $chippedId, $damagedId] = StringsHelper::anvil($builder->getStringId());
		$geometry = new GeometryBlockComponent(NexlyGeometry::ANVIL);
		$builder->setMaterial(MaterialType::Metal);
		$builder->addComponent($geometry);
		$builder->addComponent(new OnInteractBlockComponent());
		$builder->mapFlattenedId(FlattenedIdModel::create($block)
			->idComponents([new ValueFromStringProperty("id", IntFromRawStateMap::string([
				Anvil::UNDAMAGED => $undamagedId,
				Anvil::SLIGHTLY_DAMAGED => $chippedId,
				Anvil::VERY_DAMAGED => $damagedId
			]), static fn (Anvil $state) : int => $state->getDamage(), static fn (Anvil $state, int $damage) => $state->setDamage($damage))]));
		foreach ([$undamagedId => "flattened_anvil_top", $chippedId => "chipped_anvil_top", $damagedId => "damaged_anvil_top"] as $id => $top) {
			$material = new MaterialComponent([
				new Material("flattened_anvil_base"),
				new Material($top, target: "top")
			]);
			$visual = new ItemVisualBlockComponent($geometry, $material);
			if ($id === $undamagedId) {
				$builder->addComponent($material)->addComponent($visual);
			} else {
				$builder->addPaletteEntry($id, asItem: true, componentOverrides: [$material, $visual]);
			}
		}
		$builder->addTrait(new BlockTrait(
			TraitId::PLACEMENT_DIRECTION,
			new TraitState(TraitStateId::CARDINAL_DIRECTION),
			rotationOffset: 90.0
		));
		$builder->addProperty(CommonProperties::getInstance()->horizontalFacingCardinal);
		$builder->setMapper(AnvilBlockMapper::class);
	}

	public static function makeLantern(Builder $builder, Lantern $block) : void
	{
		$builder->addProperty(new BoolProperty(
			StateNames::HANGING,
			static fn (Lantern $state) : bool => $state->isHanging(),
			static fn (Lantern $state, bool $value) => $state->setHanging($value)
		));
		$texture = $block instanceof CopperMaterial ? "copper_lantern" : ($block->getLightLevel() === 10 ? "soul_lantern" : "lantern");
		if ($block instanceof CopperMaterial) {
			foreach (self::copperVariants($builder, $block) as $id => $prefix) {
				$variant = new MaterialComponent([new Material($prefix . $texture, target: "lantern", renderMethod: RenderMethod::ALPHA_TEST)]);
				$builder->addPaletteEntry($id, asItem: true, componentOverrides: [$variant]);
				$builder->setItemIcon("nexly_item_" . $prefix . $texture, $id);
			}
		}
		$builder->addComponent((new GeometryBlockComponent(NexlyGeometry::LANTERN))->add("standing", true)->add("hanging", false));
		$builder->addComponent(new MaterialComponent([new Material($texture, target: "lantern", renderMethod: RenderMethod::ALPHA_TEST)]));
		$builder->setItemIcon("nexly_item_" . $texture);
		$builder->setMapper(LanternBlockMapper::class);
	}

	public static function makeRail(Builder $builder, Rail $block) : void
	{
		$builder->addProperty(new IntProperty(
			StateNames::RAIL_DIRECTION,
			0,
			9,
			static fn (Rail $state) : int => $state->getShape(),
			static fn (Rail $state, int $value) => $state->setShape($value)
		));
		self::addRailMapper($builder, $block);
	}

	public static function makePoweredRail(Builder $builder, PoweredRail $block) : void
	{
		$builder->addProperty(new IntProperty(
			StateNames::RAIL_DIRECTION,
			0,
			5,
			static fn (PoweredRail $state) : int => $state->getShape(),
			static fn (PoweredRail $state, int $value) => $state->setShape($value)
		));
		$builder->addProperty(new BoolProperty(
			StateNames::RAIL_DATA_BIT,
			static fn (PoweredRail $state) : bool => $state->isPowered(),
			static fn (PoweredRail $state, bool $value) => $state->setPowered($value)
		));
		self::addRailMapper($builder, $block);
	}

	public static function makeDetectorRail(Builder $builder, DetectorRail $block) : void
	{
		$builder->addProperty(new IntProperty(
			StateNames::RAIL_DIRECTION,
			0,
			5,
			static fn (DetectorRail $state) : int => $state->getShape(),
			static fn (DetectorRail $state, int $value) => $state->setShape($value)
		));
		$builder->addProperty(new BoolProperty(
			StateNames::RAIL_DATA_BIT,
			static fn (DetectorRail $state) : bool => $state->isActivated(),
			static fn (DetectorRail $state, bool $value) => $state->setActivated($value)
		));
		self::addRailMapper($builder, $block);
	}

	public static function makeActivatorRail(Builder $builder, ActivatorRail $block) : void
	{
		$builder->addProperty(new IntProperty(
			StateNames::RAIL_DIRECTION,
			0,
			5,
			static fn (ActivatorRail $state) : int => $state->getShape(),
			static fn (ActivatorRail $state, int $value) => $state->setShape($value)
		));
		$builder->addProperty(new BoolProperty(
			StateNames::RAIL_DATA_BIT,
			static fn (ActivatorRail $state) : bool => $state->isPowered(),
			static fn (ActivatorRail $state, bool $value) => $state->setPowered($value)
		));
		self::addRailMapper($builder, $block);
	}

	private static function addRailMapper(Builder $builder, Block $block) : void
	{
		$geometry = (new GeometryBlockComponent(NexlyGeometry::RAIL))->add("flat", true)->add("ascending", false);
		$material = RailBlockMapper::getBaseMaterials($block);
		$builder->addComponent($geometry)->addComponent($material);
		$builder->setItemIcon($material->getMaterials()[0]->getTexture());
		$builder->setMapper(RailBlockMapper::class);
	}

	private static function addVerticalHalf(Builder $builder) : void
	{
		$builder->addTrait(new BlockTrait(TraitId::PLACEMENT_POSITION, new TraitState(TraitStateId::VERTICAL_HALF)));
		$builder->addProperty(new PlacementProperty(StateNames::MC_VERTICAL_HALF));
	}

	private static function addTwoBlockTrait(Builder $builder) : void
	{
		$builder->addTrait(new BlockTrait(
			TraitId::MULTI_BLOCK,
			new TraitState(TraitStateId::MULTI_BLOCK_PART),
			multiBlockDirection: Face::UP,
			multiBlockParts: 2
		));
		$builder->addProperty(new TwoBlockPartProperty());
	}

	public static function makeDoublePlant(Builder $builder, DoublePlant $block) : void
	{
		self::addTwoBlockTrait($builder);
		self::makeCrossPlant($builder, $block);
		foreach (["_bottom", "_top"] as $part => $suffix) {
			$material = new Material($builder->getName() . $suffix, renderMethod: RenderMethod::ALPHA_TEST_SINGLE_SIDED, ambientOcclusion: 0.0, faceDimming: false);
			$builder->addPermutation(Permutation::create(MolangHelper::stateEquals("minecraft:multi_block_part", $part))
				->addComponent(new MaterialComponent([$material])));
		}
	}

	/**
	 * Create permutations for glass pane blocks
	 */
	public static function makeGlassPane(Builder $builder, GlassPane $block) : void
	{
		if (!$block instanceof NexlyGlassPane) {
			throw new RuntimeException("Glass pane blocks must extend " . NexlyGlassPane::class . " to be registered.");
		}

		$builder->addComponent($material = new MaterialComponent([new Material($builder->getName(), renderMethod: RenderMethod::BLEND)]));
		$builder->addTrait(new BlockTrait(TraitId::CONNECTION, new TraitState(TraitStateId::CARDINAL_CONNECTIONS)));
		self::addStateProperties($builder, CommonProperties::getInstance()->horizontalConnectionProperties, [
			StateNames::MC_CONNECTION_NORTH,
			StateNames::MC_CONNECTION_SOUTH,
			StateNames::MC_CONNECTION_WEST,
			StateNames::MC_CONNECTION_EAST
		]);

		$n = MolangHelper::stateEquals(StateNames::MC_CONNECTION_NORTH, true);
		$s = MolangHelper::stateEquals(StateNames::MC_CONNECTION_SOUTH, true);
		$w = MolangHelper::stateEquals(StateNames::MC_CONNECTION_WEST, true);
		$e = MolangHelper::stateEquals(StateNames::MC_CONNECTION_EAST, true);

		$notN = MolangHelper::stateEquals(StateNames::MC_CONNECTION_NORTH, false);
		$notS = MolangHelper::stateEquals(StateNames::MC_CONNECTION_SOUTH, false);
		$notW = MolangHelper::stateEquals(StateNames::MC_CONNECTION_WEST, false);
		$notE = MolangHelper::stateEquals(StateNames::MC_CONNECTION_EAST, false);

		$straightNS = MolangHelper::and($n, $s);
		$straightEW = MolangHelper::and($e, $w);

		$onlyN = MolangHelper::and($n, $notS, $notE, $notW);
		$onlyS = MolangHelper::and($s, $notN, $notE, $notW);
		$onlyE = MolangHelper::and($e, $notN, $notS, $notW);
		$onlyW = MolangHelper::and($w, $notN, $notS, $notE);

		$noConnections = MolangHelper::and($notN, $notS, $notE, $notW);
		$hasNS = MolangHelper::or($n, $s);
		$hasEW = MolangHelper::or($e, $w);

		$isCorner = MolangHelper::and($hasNS, $hasEW, MolangHelper::not($straightNS), MolangHelper::not($straightEW));
		$showBone = MolangHelper::or($noConnections, $isCorner);

		$builder->addComponent(
			$geometryComponent = (new GeometryBlockComponent(NexlyGeometry::GLASS_PANE))
				->add("bone", $showBone)
				->add("straight_ns", $straightNS)
				->add("straight_ew", $straightEW)
				->add("end_n", $onlyN)
				->add("end_s", $onlyS)
				->add("end_e", $onlyE)
				->add("end_w", $onlyW)
				->add("n", MolangHelper::and($n, MolangHelper::not($straightNS), MolangHelper::not($onlyN)))
				->add("s", MolangHelper::and($s, MolangHelper::not($straightNS), MolangHelper::not($onlyS)))
				->add("e", MolangHelper::and($e, MolangHelper::not($straightEW), MolangHelper::not($onlyE)))
				->add("w", MolangHelper::and($w, MolangHelper::not($straightEW), MolangHelper::not($onlyW)))
		);
		$builder->addComponent(new ItemVisualBlockComponent(new GeometryBlockComponent(NexlyGeometry::GLASS_PANE . "_render"), $material));

		if ($block instanceof Colored) {
			self::makeSimpleColored($builder, $block);
		}
		$builder->setMapper(GlassPaneBlockMapper::class);
	}

	/**
	 * Create permutations for lever blocks.
	 */
	public static function makeLever(Builder $builder, Lever $block) : void
	{
		$builder->addProperty(new ValueFromStringProperty(
			StateNames::LEVER_DIRECTION,
			ValueMappings::getInstance()->leverFacing,
			static fn (Lever $state) : LeverFacing => $state->getFacing(),
			static fn (Lever $state, LeverFacing $value) => $state->setFacing($value)
		));
		$builder->addProperty(new BoolProperty(
			StateNames::OPEN_BIT,
			static fn (Lever $state) : bool => $state->isActivated(),
			static fn (Lever $state, bool $value) => $state->setActivated($value)
		));

		$builder->addComponent(
			(new GeometryBlockComponent(NexlyGeometry::LEVER))
				->add("on", MolangHelper::stateEquals(StateNames::OPEN_BIT, true))
				->add("off", MolangHelper::stateEquals(StateNames::OPEN_BIT, false))
		);
		$material = new MaterialComponent([
			new Material("lever_particle", target: "base", renderMethod: RenderMethod::ALPHA_TEST),
			new Material("lever", target: "handle", renderMethod: RenderMethod::ALPHA_TEST)
		]);
		$builder->addComponent($material);
		$builder->setItemIcon("nexly_item_lever");
		$builder->addComponent(new CollisionBoxBlockComponent(false));
		$builder->addComponent(new OnInteractBlockComponent());

		$builder->setMapper(LeverBlockMapper::class);
	}

	/**
	 * Create permutations for slime blocks.
	 */
	public static function makeSlime(Builder $builder, Slime $block) : void
	{
		$builder->addComponent(new GeometryBlockComponent(NexlyGeometry::SLIME));
		$builder->addComponent(new MaterialComponent([new Material($builder->getName(), renderMethod: RenderMethod::BLEND)]));
	}

	/**
	 * Create permutations for cactus blocks.
	 */
	public static function makeCactus(Builder $builder, Cactus $block) : void
	{
		$builder->addProperty(new IntProperty(
			StateNames::AGE,
			0,
			Cactus::MAX_AGE,
			static fn (Cactus $state) : int => $state->getAge(),
			static fn (Cactus $state, int $value) => $state->setAge($value)
		));
		$builder->addComponent(new GeometryBlockComponent(NexlyGeometry::CACTUS));
		$builder->addComponent(new MaterialComponent([
			new Material($builder->getName() . "_top", target: Target::UP, renderMethod: RenderMethod::ALPHA_TEST_SINGLE_SIDED),
			new Material($builder->getName() . "_bottom", target: Target::DOWN, renderMethod: RenderMethod::ALPHA_TEST_SINGLE_SIDED),
			new Material($builder->getName() . "_side", target: Target::ALL, renderMethod: RenderMethod::ALPHA_TEST_SINGLE_SIDED),
		]));
		$builder->addComponent(new SelectionBoxBlockComponent(true, [new BoxCollision(new Vector3(-7.0, 0.0, -7.0), new Vector3(14.0, 16.0, 14.0))]));
	}

	public static function makeGlass(Builder $builder, Glass $block) : void
	{
		$builder->addComponent(new MaterialComponent([new Material($builder->getName(), renderMethod: RenderMethod::BLEND)]));
		if ($block instanceof Colored) {
			self::makeSimpleColored($builder, $block);
		}
		$builder->addComponent(new GeometryBlockComponent(identifier: NexlyGeometry::GLASS, cullingType: CullingType::GLASS));
	}

	/**
	 * Create permutations for colored blocks.
	 */
	public static function makeSimpleColored(Builder $builder, Block $block) : void
	{
		if (!$block instanceof Colored) {
			throw new RuntimeException("The block must implement the Colored interface to use makeSimpleColored.");
		}

		$stringId = $builder->getStringId();
		$baseColor = $block->getColor();
		$idParts = StringsHelper::coloredIdParts($stringId, $baseColor);
		// Keep the original identifier for the base colour, even when it contains no colour token.
		$colorMap = EnumFromRawStateMap::string(DyeColor::class, static function (DyeColor $color) use ($idParts, $baseColor, $stringId) : string {
			if ($color === $baseColor) {
				return $stringId;
			}
			$name = strtolower($color->name);
			return $idParts === null ? $stringId . "_" . $name : $idParts[0] . $name . $idParts[1];
		});
		$builder->mapFlattenedId(FlattenedIdModel::create($block)->idComponents([
			new ValueFromStringProperty("color", $colorMap,
				static fn (Colored $state) : DyeColor => $state->getColor(),
				static fn (Colored $state, DyeColor $color) => $state->setColor($color)
			)
		]));
		$materials = $builder->getComponent(BlockComponentIds::MATERIAL_INSTANCES);
		foreach ($colorMap->getRawToValueMap() as $variantId => $color) {
			if ($variantId === $stringId) {
				continue;
			}

			$rgb = $color->getRgbValue();
			$overrides = [new MapColorBlockComponent([$rgb->getR(), $rgb->getG(), $rgb->getB()])];
			if ($materials instanceof MaterialInstancesBlockComponent) {
				$overrides[] = $variantMaterial = new MaterialInstancesBlockComponent(
					array_map(
						static fn (Material $material) => $material->withTexture($idParts === null && $material->getTexture() === $builder->getName()
							? $builder->getName() . "_" . strtolower($color->name)
							: StringsHelper::recolor($material->getTexture(), $baseColor, $color)),
						$materials->getMaterials()
					),
					$materials->getMappings()
				);
				if ($block instanceof GlassPane) {
					$overrides[] = new ItemVisualBlockComponent(new GeometryBlockComponent(NexlyGeometry::GLASS_PANE . "_render"), $variantMaterial);
				} elseif ($block instanceof DyedCandle) {
					$overrides[] = ItemVisualBlockComponent::sprite("nexly_item_" . strtolower($color->name) . "_candle");
				}
			}
			$builder->addPaletteEntry($variantId, asItem: true, componentOverrides: $overrides);
		}
	}

	/** @return \Generator<string, string> Additional identifier => oxidation texture prefix. */
	private static function copperVariants(Builder $builder, Block&CopperMaterial $block) : \Generator
	{
		[$namespace, $name] = explode(":", $builder->getStringId(), 2);
		$prefixes = CommonProperties::getInstance()->copperIdPrefixes;
		$prefixes[0] = $namespace . ":";
		$builder->mapFlattenedId(FlattenedIdModel::create($block)->idComponents([...$prefixes, $name]));
		foreach (CopperOxidation::cases() as $stage) {
			foreach ([false, true] as $waxed) {
				if (!$waxed && $stage === CopperOxidation::NONE) {
					continue;
				}
				$variant = (clone $block)->setOxidation($stage)->setWaxed($waxed);
				$prefix = $prefixes[2]->serializePlain($variant);
				yield $prefixes[0] . $prefixes[1]->serializePlain($variant) . $prefix . $name => $prefix;
			}
		}
	}

	private static function getWoodTexture(WoodMaterial $block, bool $trapdoor = false) : string
	{
		$woodType = $block->getWoodType();
		if ($trapdoor) {
			return match ($woodType) {
				WoodType::OAK => "trapdoor",
				WoodType::SPRUCE => "spruce_trapdoor",
				WoodType::BIRCH => "birch_trapdoor",
				WoodType::JUNGLE => "jungle_trapdoor",
				WoodType::ACACIA => "acacia_trapdoor",
				WoodType::DARK_OAK => "dark_oak_trapdoor",
				default => strtolower($woodType->name) . "_trapdoor",
			};
		}

		return match ($woodType) {
			WoodType::OAK => "wood_oak",
			WoodType::SPRUCE => "wood_spruce",
			WoodType::BIRCH => "wood_birch",
			WoodType::JUNGLE => "wood_jungle",
			WoodType::ACACIA => "wood_acacia",
			WoodType::DARK_OAK => "wood_big_oak",
			default => strtolower($woodType->name) . "_planks",
		};
	}

	/**
	 * @param StateDescriptor[] $descriptors
	 * @param list<string>      $stateNames
	 */
	private static function addStateProperties(Builder $builder, array $descriptors, array $stateNames) : void
	{
		$byName = [];
		foreach ($descriptors as $descriptor) {
			$byName[$descriptor->getName()] = $descriptor;
		}
		foreach ($stateNames as $name) {
			$descriptor = $byName[$name] ?? throw new RuntimeException("PocketMine does not provide a descriptor for block state '$name'.");
			$builder->addProperty($descriptor);
		}
	}
}
