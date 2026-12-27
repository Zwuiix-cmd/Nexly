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

use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\Button;
use pocketmine\block\DetectorRail;
use pocketmine\block\Lever;
use pocketmine\block\RedstoneComparator;
use pocketmine\block\RedstoneRepeater;
use pocketmine\block\RedstoneTorch;
use pocketmine\block\RedstoneWire;
use pocketmine\block\SimplePressurePlate;
use pocketmine\block\tile\Container;
use pocketmine\block\utils\AnalogRedstoneSignalEmitter;
use pocketmine\block\utils\RedstoneWireConnectionType;
use pocketmine\block\WeightedPressurePlate;
use pocketmine\entity\Entity;
use pocketmine\inventory\CallbackInventoryListener;
use pocketmine\inventory\Inventory;
use pocketmine\math\Facing;
use pocketmine\world\Position;
use function floor;
use function is_a;
use function max;
use function min;

/**
 * Signal received at a block, with directional output measured from the source.
 */
final class Power
{
	public static function input(Block $target) : int
	{
		$power = 0;
		foreach (Facing::ALL as $face) {
			$power = max($power, self::from($target, $face));
			if ($power === 15) {
				break;
			}
		}
		return $power;
	}

	public static function output(Block $source, int $towards) : int
	{
		return match (true) {
			$source->getTypeId() === BlockTypeIds::REDSTONE => 15,
			$source instanceof Lever => $source->isActivated() ? 15 : 0,
			$source instanceof Button, $source instanceof SimplePressurePlate => $source->isPressed() ? 15 : 0,
			$source instanceof DetectorRail => $source->isActivated() ? 15 : 0,
			$source instanceof RedstoneTorch => $source->isLit() && $towards !== Facing::opposite($source->getFacing()) ? 15 : 0,
			$source instanceof RedstoneRepeater => $source->isPowered() && $towards === Facing::opposite($source->getFacing()) ? 15 : 0,
			$source instanceof RedstoneComparator => $towards === Facing::opposite($source->getFacing()) ? $source->getOutputSignalStrength() : 0,
			$source instanceof RedstoneWire && $towards === Facing::UP => 0,
			$source instanceof RedstoneWire && $towards !== Facing::DOWN
				&& $source->getConnection($towards) === RedstoneWireConnectionType::NONE
				&& self::hasConnections($source) => 0,
			$source instanceof AnalogRedstoneSignalEmitter => $source->getOutputSignalStrength(),
			default => RedstoneComponents::output($source, $towards)
		};
	}

	private static function hasConnections(RedstoneWire $wire) : bool
	{
		foreach (Facing::HORIZONTAL as $face) {
			if ($wire->getConnection($face) !== RedstoneWireConnectionType::NONE) {
				return true;
			}
		}
		return false;
	}

	/** Read one adjacent source, allowing a single strongly powered solid in between. */
	public static function from(Block $target, int $face, bool $wire = false) : int
	{
		$source = $target->getSide($face);
		$direct = self::output($source, Facing::opposite($face));
		if ($direct === 15 || !RedstoneComponents::conducts($source)) {
			return $direct;
		}
		$strength = $direct;
		foreach (Facing::ALL as $side) {
			if ($side === Facing::opposite($face)) {
				continue;
			}
			$emitter = $source->getSide($side);
			$strong = match (true) {
				$emitter instanceof Lever => $emitter->getFacing()->getFacing() === $side,
				$emitter instanceof Button => $emitter->getFacing() === $side,
				$emitter instanceof SimplePressurePlate, $emitter instanceof WeightedPressurePlate, $emitter instanceof DetectorRail => $side === Facing::UP,
				$emitter instanceof RedstoneTorch => $side === Facing::DOWN,
				$emitter instanceof RedstoneComparator, $emitter instanceof RedstoneRepeater => true,
				// Weak power can operate mechanisms, but must never re-power dust.
				$emitter instanceof RedstoneWire => !$wire,
				default => RedstoneComponents::strongFace($emitter) === Facing::opposite($side),
			};
			if ($strong) {
				$strength = max($strength, self::output($emitter, Facing::opposite($side)));
			}
		}
		return $strength;
	}

	/** @var \WeakMap<Inventory, array<string, true>>|null */
	private static ?\WeakMap $observed = null;

	public static function comparatorInput(RedstoneComparator $block) : int
	{
		$face = $block->getFacing();
		$signal = self::from($block, $face);
		$candidate = $block->getSide($face);
		for ($distance = 1; $distance <= 2; ++$distance) {
			if ($candidate instanceof DetectorRail) {
				// The ordinary circuit output stays at 15 during the detection
				// window. A comparator measures only the cart currently present.
				return $candidate->isActivated() ? self::cartSignal(MinecartEntities::onDetector($candidate)) : 0;
			}
			$tileType = $candidate->getIdInfo()->getTileClass();
			if ($tileType !== null && is_a($tileType, Container::class, true)) {
				$pos = $candidate->getPosition();
				$tile = $pos->getWorld()->getTile($pos);
				if ($tile instanceof Container) {
					$inventory = $tile->getInventory();
					self::watchContainer($inventory, $block->getSide($face)->getPosition());
					return self::fullness($inventory);
				}
			}
			// A measurable target behind a conductor takes precedence in
			// Bedrock even when the intervening block is powered at level 15.
			if ($distance === 2 || !RedstoneComponents::conducts($candidate)) {
				break;
			}
			$candidate = $candidate->getSide($face);
		}
		return $signal;
	}

	private static function watchContainer(Inventory $inventory, Position $position) : void
	{
		self::$observed ??= new \WeakMap();
		$key = $position->getFloorX() . ":" . $position->getFloorY() . ":" . $position->getFloorZ();
		if (isset(self::$observed[$inventory][$key])) {
			return;
		}
		$seen = self::$observed[$inventory] ?? [];
		$seen[$key] = true;
		self::$observed[$inventory] = $seen;
		$pos = clone $position;
		$inventory->getListeners()->add(CallbackInventoryListener::onAnyChange(static function (Inventory $inventory) use ($pos) : void {
			if ($pos->isValid()) {
				$pos->getWorld()->notifyNeighbourBlockUpdate($pos);
			}
		}));
	}

	public static function cartSignal(?Entity $cart) : int
	{
		$storage = MinecartEntities::storage($cart);
		return $storage !== null ? self::fullness($storage) : 0;
	}

	public static function fullness(Inventory $inventory) : int
	{
		$fill = 0.0;
		foreach ($inventory->getContents() as $stack) {
			$fill += $stack->getCount() / min($stack->getMaxStackSize(), $inventory->getMaxStackSize());
		}
		return $fill > 0.0 ? min(15, 1 + (int) floor(14 * $fill / $inventory->getSize())) : 0;
	}
}
