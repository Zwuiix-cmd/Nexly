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

namespace Nexly\Blocks\Vanilla;

use Nexly\Blocks\Redstone\NexlyActivatorRail;
use Nexly\Blocks\Redstone\NexlyComparator;
use Nexly\Blocks\Redstone\NexlyDetectorRail;
use Nexly\Blocks\Redstone\NexlyHeavyPressurePlate;
use Nexly\Blocks\Redstone\NexlyHopper;
use Nexly\Blocks\Redstone\NexlyLever;
use Nexly\Blocks\Redstone\NexlyLightPressurePlate;
use Nexly\Blocks\Redstone\NexlyPoweredRail;
use Nexly\Blocks\Redstone\NexlyRedstoneTorch;
use Nexly\Blocks\Redstone\NexlyRedstoneWire;
use Nexly\Blocks\Redstone\NexlyRepeater;
use Nexly\Blocks\Redstone\NexlyStoneButton;
use Nexly\Blocks\Redstone\NexlyStonePressurePlate;
use Nexly\Blocks\Redstone\NexlyWeightedPressurePlate;
use Nexly\Blocks\Redstone\NexlyWoodenButton;
use Nexly\Blocks\Redstone\NexlyWoodenPressurePlate;
use Nexly\Blocks\Redstone\PressurePlateSettings;
use pocketmine\block\ActivatorRail;
use pocketmine\block\Anvil;
use pocketmine\block\Block;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\Campfire;
use pocketmine\block\CopperDoor;
use pocketmine\block\CopperSlab;
use pocketmine\block\CopperStairs;
use pocketmine\block\CopperTrapdoor;
use pocketmine\block\DetectorRail;
use pocketmine\block\Door;
use pocketmine\block\Fence;
use pocketmine\block\GlassPane;
use pocketmine\block\Hopper;
use pocketmine\block\Lever;
use pocketmine\block\PoweredRail;
use pocketmine\block\RedstoneComparator;
use pocketmine\block\RedstoneRepeater;
use pocketmine\block\RedstoneTorch;
use pocketmine\block\RedstoneWire;
use pocketmine\block\Slab;
use pocketmine\block\SoulCampfire;
use pocketmine\block\StainedGlassPane;
use pocketmine\block\Stair;
use pocketmine\block\StoneButton;
use pocketmine\block\StonePressurePlate;
use pocketmine\block\Trapdoor;
use pocketmine\block\WeightedPressurePlate;
use pocketmine\block\WeightedPressurePlateHeavy;
use pocketmine\block\WeightedPressurePlateLight;
use pocketmine\block\WoodenButton;
use pocketmine\block\WoodenDoor;
use pocketmine\block\WoodenPressurePlate;
use pocketmine\block\WoodenSlab;
use pocketmine\block\WoodenStairs;
use pocketmine\block\WoodenTrapdoor;
use pocketmine\math\Facing;
use function in_array;

/**
 * Apply the built-in behaviour only to exact PocketMine prototypes.
 */
final class NativeBlockAdapter
{
	public static function adapt(Block $block) : Block
	{
		// Subclasses may implement their own placement, interaction and state encoding.
		$class = $block::class;
		if (!in_array($class, [
			Anvil::class, Door::class, WoodenDoor::class, CopperDoor::class, Trapdoor::class,
			Slab::class, WoodenSlab::class, CopperSlab::class, Stair::class, WoodenStairs::class, CopperStairs::class,
			WoodenTrapdoor::class, CopperTrapdoor::class,
			Fence::class, GlassPane::class, StainedGlassPane::class, Campfire::class, SoulCampfire::class,
			StonePressurePlate::class, WoodenPressurePlate::class, WeightedPressurePlate::class, WeightedPressurePlateHeavy::class, WeightedPressurePlateLight::class,
			DetectorRail::class, PoweredRail::class, ActivatorRail::class, Hopper::class, Lever::class, StoneButton::class, WoodenButton::class,
			RedstoneRepeater::class, RedstoneComparator::class, RedstoneWire::class, RedstoneTorch::class,
		], true)) {
			return $block;
		}
		$id = $block->getIdInfo();
		$name = $block->getName();
		$info = new BlockTypeInfo($block->getBreakInfo(), $block->getTypeTags(), $block->getEnchantmentTags());
		if ($block instanceof Slab || $block instanceof Stair || $block instanceof WoodenTrapdoor || $block instanceof CopperTrapdoor) {
			$result = match ($class) {
				Slab::class => new NexlySlab($id, $name, $info),
				WoodenSlab::class => new NexlyWoodenSlab($id, $name, $info, $block->getWoodType()),
				CopperSlab::class => (new NexlyCopperSlab($id, $name, $info))->setOxidation($block->getOxidation())->setWaxed($block->isWaxed()),
				Stair::class => new NexlyStair($id, $name, $info),
				WoodenStairs::class => new NexlyWoodenStairs($id, $name, $info, $block->getWoodType()),
				CopperStairs::class => (new NexlyCopperStairs($id, $name, $info))->setOxidation($block->getOxidation())->setWaxed($block->isWaxed()),
				WoodenTrapdoor::class => new NexlyWoodenTrapdoor($id, $name, $info, $block->getWoodType()),
				CopperTrapdoor::class => (new NexlyCopperTrapdoor($id, $name, $info))->setOxidation($block->getOxidation())->setWaxed($block->isWaxed()),
			};
			if ($block instanceof Slab) {
				return $result->setSlabType($block->getSlabType());
			}
			$result->setFacing($block->getFacing());
			return $block instanceof Stair
				? $result->setShape($block->getShape())->setUpsideDown($block->isUpsideDown())
				: $result->setTop($block->isTop())->setOpen($block->isOpen());
		}
		if ($block instanceof Campfire) {
			$fire = $block instanceof SoulCampfire ? new NexlyWaterSoulCampfire($id, $name, $info) : new NexlyWaterCampfire($id, $name, $info);
			return $fire->setFacing($block->getFacing())->setLit($block->isLit());
		}
		if ($block instanceof Fence || $block instanceof GlassPane) {
			$connected = match ($class) {
				Fence::class => new NexlyFence($id, $name, $info),
				StainedGlassPane::class => (new NexlyStainedGlassPane($id, $name, $info))->setColor($block->getColor()),
				default => new NexlyGlassPane($id, $name, $info),
			};
			foreach (Facing::HORIZONTAL as $face) {
				$connected->setConnectedAt($face, $block->isConnectedAt($face));
			}
			return $connected;
		}
		if ($block instanceof Anvil) {
			return (new NexlyAnvil($id, $name, $info))->setDamage($block->getDamage())->setFacing($block->getFacing());
		}
		if ($block instanceof Hopper) {
			return (new NexlyHopper($id, $name, $info))->setFacing($block->getFacing())->setPowered($block->isPowered());
		}
		if ($block instanceof Lever) {
			return (new NexlyLever($id, $name, $info))->setFacing($block->getFacing())->setActivated($block->isActivated());
		}
		if ($block instanceof StoneButton || $block instanceof WoodenButton) {
			$button = $block instanceof WoodenButton
				? new NexlyWoodenButton($id, $name, $info, $block->getWoodType())
				: new NexlyStoneButton($id, $name, $info);
			return $button->setFacing($block->getFacing())->setPressed($block->isPressed());
		}
		if ($block instanceof StonePressurePlate || $block instanceof WoodenPressurePlate) {
			$delay = PressurePlateSettings::delay($block);
			$plate = $block instanceof WoodenPressurePlate
				? new NexlyWoodenPressurePlate($id, $name, $info, $block->getWoodType(), $delay)
				: new NexlyStonePressurePlate($id, $name, $info, $delay);
			return $plate->setPressed($block->isPressed());
		}
		if ($block instanceof WeightedPressurePlate) {
			// Older PocketMine plugins may still use the two specific subclasses.
			$type = match ($class) {
				WeightedPressurePlateHeavy::class => NexlyHeavyPressurePlate::class,
				WeightedPressurePlateLight::class => NexlyLightPressurePlate::class,
				default => NexlyWeightedPressurePlate::class,
			};
			return (new $type($id, $name, $info, PressurePlateSettings::delay($block), PressurePlateSettings::factor($block)))
				->setOutputSignalStrength($block->getOutputSignalStrength());
		}
		if ($block instanceof DetectorRail) {
			return (new NexlyDetectorRail($id, $name, $info))->setShape($block->getShape())->setActivated($block->isActivated());
		}
		if ($block instanceof PoweredRail || $block instanceof ActivatorRail) {
			$rail = $block instanceof PoweredRail ? new NexlyPoweredRail($id, $name, $info) : new NexlyActivatorRail($id, $name, $info);
			return $rail->setShape($block->getShape())->setPowered($block->isPowered());
		}
		if ($block instanceof RedstoneRepeater) {
			return (new NexlyRepeater($id, $name, $info))->setFacing($block->getFacing())->setDelay($block->getDelay())
				->setLocked($block->isLocked())->setPowered($block->isPowered());
		}
		if ($block instanceof RedstoneComparator) {
			return (new NexlyComparator($id, $name, $info))->setFacing($block->getFacing())->setSubtractMode($block->isSubtractMode())
				->setPowered($block->isPowered())->setOutputSignalStrength($block->getOutputSignalStrength());
		}
		if ($block instanceof RedstoneTorch) {
			return (new NexlyRedstoneTorch($id, $name, $info))->setFacing($block->getFacing())->setLit($block->isLit());
		}
		if ($block instanceof RedstoneWire) {
			$wire = (new NexlyRedstoneWire($id, $name, $info))->setOutputSignalStrength($block->getOutputSignalStrength());
			foreach (Facing::HORIZONTAL as $face) {
				$wire->setConnection($face, $block->getConnection($face));
			}
			return $wire;
		}
		$result = match ($class) {
			Door::class => new IronDoor($id, $name, $info),
			WoodenDoor::class => new NexlyWoodenDoor($id, $name, $info, $block->getWoodType()),
			CopperDoor::class => (new NexlyCopperDoor($id, $name, $info))->setOxidation($block->getOxidation())->setWaxed($block->isWaxed()),
			Trapdoor::class => new IronTrapdoor($id, $name, $info),
		};
		$result->setFacing($block->getFacing())->setTop($block->isTop())->setOpen($block->isOpen());
		if ($result instanceof Door) {
			$result->setHingeRight($block->isHingeRight());
		}
		return $result;
	}
}
