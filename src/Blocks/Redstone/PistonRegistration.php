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

use InvalidArgumentException;
use Nexly\Blocks\BlockBuilder;
use Nexly\Blocks\Components\CollisionBoxBlockComponent;
use Nexly\Blocks\Components\GeometryBlockComponent;
use Nexly\Blocks\Components\ItemVisualBlockComponent;
use Nexly\Blocks\Components\MaterialInstancesBlockComponent;
use Nexly\Blocks\Components\MovableBlockComponent;
use Nexly\Blocks\Components\SelectionBoxBlockComponent;
use Nexly\Blocks\Components\TransformationBlockComponent;
use Nexly\Blocks\Components\Types\BoxCollision;
use Nexly\Blocks\Components\Types\Material;
use Nexly\Blocks\Components\Types\MovementType;
use Nexly\Blocks\NexlyBlocks;
use Nexly\Blocks\Permutations\Permutation;
use Nexly\Helpers\MolangHelper;
use Nexly\Items\Creative\CreativeInfo;
use pocketmine\block\BlockBreakInfo;
use pocketmine\block\BlockIdentifier;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\BlockTypeInfo;
use pocketmine\data\bedrock\block\convert\FlattenedIdModel;
use pocketmine\data\bedrock\block\convert\property\BoolFromStringProperty;
use pocketmine\data\bedrock\block\convert\property\BoolProperty;
use pocketmine\data\bedrock\block\convert\property\IntProperty;
use pocketmine\inventory\CreativeCategory;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use function array_unique;
use function count;
use function preg_match;

final class PistonRegistration
{
	private const FACING = 'nexly:piston_facing';
	private const EXTENDED = 'nexly:piston_extended';
	private const STICKY = 'nexly:piston_sticky';
	private const BASE = 'geometry.nexly_piston';
	private const EXTENDED_BASE = 'geometry.nexly_piston_extended';
	private const HEAD = 'geometry.nexly_piston_head';

	/**
	 * Register during plugin startup, before the Nexly palette is applied.
	 *
	 * @return array{base: BlockBuilder, head: BlockBuilder}
	 */
	public static function register(string $pistonId, string $stickyPistonId, string $headId, ?int $honeyTypeId = null, bool $creative = true) : array
	{
		$ids = [$pistonId, $stickyPistonId, $headId];
		if (count(array_unique($ids)) !== 3) {
			throw new InvalidArgumentException('Piston identifiers must be distinct');
		}
		foreach ($ids as $id) {
			if (!preg_match('/^(?!minecraft:)[a-z0-9_.-]+:[a-z0-9_.-]+$/D', $id)) {
				throw new InvalidArgumentException("Invalid piston identifier '$id'");
			}
		}

		$baseTypeId = BlockTypeIds::newId();
		$headTypeId = BlockTypeIds::newId();
		$baseFactory = static fn(int $id) : NexlyPiston => new NexlyPiston(
			new BlockIdentifier($id), 'Piston', new BlockTypeInfo(BlockBreakInfo::pickaxe(1.5)), $headTypeId, $honeyTypeId
		);
		$headFactory = static fn(int $id) : NexlyPistonHead => NexlyPistonHead::create($id, $baseTypeId);
		$base = NexlyBlocks::buildComplex($pistonId, $baseFactory, new CreativeInfo(CreativeCategory::ITEMS))
			->setNumericId($baseTypeId)
			->addProperty(self::facingProperty())
			->addProperty(new BoolProperty(self::EXTENDED, static fn(NexlyPiston $b) : bool => $b->isExtended(),
				static fn(NexlyPiston $b, bool $value) => $b->setExtended($value)))
			->addComponent(new MovableBlockComponent(MovementType::IMMOVABLE))
			->addComponent(new GeometryBlockComponent(self::BASE))
			->addComponent(self::materials(false))
			->addComponent(new ItemVisualBlockComponent(new GeometryBlockComponent(self::BASE), self::materials(false)));
		$base->mapFlattenedId(FlattenedIdModel::create($baseFactory($baseTypeId))->idComponents([
			new BoolFromStringProperty('id', $pistonId, $stickyPistonId, static fn(NexlyPiston $b) : bool => $b->isSticky(),
				static fn(NexlyPiston $b, bool $value) => $b->setSticky($value))
		]));
		$base->addPaletteEntry($stickyPistonId, asItem: true, componentOverrides: [
			self::materials(true),
			new ItemVisualBlockComponent(new GeometryBlockComponent(self::BASE), self::materials(true))
		]);

		$head = NexlyBlocks::buildComplex($headId, $headFactory, CreativeInfo::hidden())
			->setNumericId($headTypeId)
			->addProperty(self::facingProperty())
			->addProperty(new BoolProperty(self::STICKY, static fn(NexlyPistonHead $b) : bool => $b->isSticky(),
				static fn(NexlyPistonHead $b, bool $value) => $b->setSticky($value)))
			->addComponent(new MovableBlockComponent(MovementType::IMMOVABLE))
			->addComponent(new GeometryBlockComponent(self::HEAD))
			->addComponent(self::materials(false));
		$head->addPermutation(Permutation::create(MolangHelper::stateEquals(self::STICKY, true))->addComponent(self::materials(true)));

		$fullBox = new BoxCollision(new Vector3(-8, 0, -8), new Vector3(16, 16, 16));
		$extendedBox = new BoxCollision(new Vector3(-8, 0, -8), new Vector3(16, 12, 16));
		$extendedRod = new BoxCollision(new Vector3(-2, 12, -2), new Vector3(4, 4, 4));
		$headPlate = new BoxCollision(new Vector3(-8, 12, -8), new Vector3(16, 4, 16));
		$headRod = new BoxCollision(new Vector3(-2, 0, -2), new Vector3(4, 12, 4));
		foreach (Facing::ALL as $facing) {
			$condition = MolangHelper::stateEquals(self::FACING, $facing);
			$rotation = new TransformationBlockComponent(rotation: self::rotation($facing));
			$base->addPermutation(Permutation::create(MolangHelper::and($condition, MolangHelper::stateEquals(self::EXTENDED, false)))
				->addComponent($rotation)
				->addComponent(new CollisionBoxBlockComponent(true, [$fullBox]))
				->addComponent(new SelectionBoxBlockComponent(true, [$fullBox])));
			$base->addPermutation(Permutation::create(MolangHelper::and($condition, MolangHelper::stateEquals(self::EXTENDED, true)))
				->addComponent($rotation)
				->addComponent(new GeometryBlockComponent(self::EXTENDED_BASE))
				->addComponent(self::materials(false, true))
				->addComponent(new CollisionBoxBlockComponent(true, [$extendedBox, $extendedRod]))
				->addComponent(new SelectionBoxBlockComponent(true, [$extendedBox, $extendedRod])));
			$head->addPermutation(Permutation::create($condition)
				->addComponent($rotation)
				->addComponent(new CollisionBoxBlockComponent(true, [$headPlate, $headRod]))
				->addComponent(new SelectionBoxBlockComponent(true, [$headPlate, $headRod])));
		}

		$head->register(false, autoload: false, asItem: false);
		$base->register($creative, autoload: false);
		return ['base' => $base, 'head' => $head];
	}

	private static function facingProperty() : IntProperty
	{
		return new IntProperty(self::FACING, Facing::DOWN, Facing::EAST,
			static fn(NexlyPiston|NexlyPistonHead $b) : int => $b->getFacing(),
			static fn(NexlyPiston|NexlyPistonHead $b, int $value) => $b->setFacing($value));
	}

	private static function rotation(int $facing) : Vector3
	{
		return match ($facing) {
			Facing::UP => new Vector3(0, 0, 0),
			Facing::DOWN => new Vector3(180, 0, 0),
			Facing::SOUTH => new Vector3(90, 0, 0),
			Facing::NORTH => new Vector3(270, 0, 0),
			Facing::EAST => new Vector3(0, 0, 270),
			Facing::WEST => new Vector3(0, 0, 90)
		};
	}

	private static function materials(bool $sticky, bool $extended = false) : MaterialInstancesBlockComponent
	{
		return new MaterialInstancesBlockComponent([
			new Material('piston_side'),
			new Material($extended ? 'piston_top' : ($sticky ? 'piston_top_sticky' : 'piston_top_normal'), 'front'),
			new Material('piston_bottom', 'back')
		]);
	}
}
