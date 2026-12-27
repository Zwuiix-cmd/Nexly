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

use Nexly\Blocks\Components\Types\LiquidTouchAction;
use pocketmine\block\Air;
use pocketmine\block\Block;
use pocketmine\block\Campfire;
use pocketmine\block\Door;
use pocketmine\block\DoublePlant;
use pocketmine\block\Liquid;
use pocketmine\block\VanillaBlocks;
use pocketmine\block\Water;
use pocketmine\event\block\BlockSpreadEvent;
use pocketmine\item\VanillaItems;
use pocketmine\math\Facing;
use pocketmine\world\Position;
use pocketmine\world\sound\FireExtinguishSound;
use pocketmine\world\World;
use function array_filter;
use function array_intersect_key;
use function count;
use function intdiv;
use function min;
use const PHP_INT_MAX;

/**
 * Simulate waterlogged cells and water directly affected by custom liquid rules.
 */
final class WaterFlow
{
	public static function at(Block $block) : ?Water
	{
		if ($block instanceof Water) {
			return $block;
		}
		return $block instanceof Waterloggable ? WaterLayer::get($block->getPosition()) : null;
	}

	public static function touchesLayer(Water $water) : bool
	{
		foreach (Facing::ALL as $face) {
			$other = $water->getSide($face);
			if ($other instanceof Waterloggable && !$water->isSource() && WaterLayer::get($other->getPosition()) !== null) {
				return true;
			}
			$action = WaterCompatibility::flowAction($other);
			if ($action === null) {
				continue;
			}
			// Native spread always replaces a flowable block and may drop its item.
			$canEnter = self::canEnter($other, Facing::opposite($face), $action);
			if ($action === LiquidTouchAction::BROKEN || ($action === LiquidTouchAction::NO_REACTION && $canEnter)
				|| $canEnter !== $other->canBeFlowedInto()) {
				return true;
			}
		}
		return false;
	}

	private static function writable(Position $pos) : bool
	{
		$world = $pos->getWorld();
		return $world->isInWorld($pos->getFloorX(), $pos->getFloorY(), $pos->getFloorZ())
			&& $world->isInLoadedTerrain($pos) && !$world->isChunkLocked($pos->getFloorX() >> 4, $pos->getFloorZ() >> 4);
	}

	public static function tick(Block $cell) : void
	{
		$water = self::at($cell);
		$pos = $cell->getPosition();
		if ($water === null || !self::writable($pos)) {
			return;
		}

		if (!$water->isSource()) {
			$next = self::incoming($cell, $water);
			if ($next === null || !$water->isSameState($next)) {
				if (!self::write($cell, $next) || $next === null) {
					return;
				}
				$cell = $pos->getWorld()->getBlock($pos);
				$water = $next;
			}
		}

		$below = self::outlet($cell, Facing::DOWN, $water);
		if ($below !== null) {
			self::spread($cell, $below, $water, 0, true);
		}

		$decay = ($water->isFalling() ? 0 : $water->getDecay()) + $water->getFlowDecayPerBlock();
		if ($decay > Liquid::MAX_DECAY || (!$water->isSource() && $below !== null)) {
			return;
		}

		$targets = [];
		foreach (Facing::HORIZONTAL as $face) {
			$next = self::outlet($cell, $face, $water);
			if ($next !== null) {
				$targets[$face] = $next;
			}
		}
		if (count($targets) > 1) {
			// PocketMine's cost calculator accepts only a destination. A valve also needs the
			// entry face, exit face and the state of the second layer at every step.
			$limit = intdiv(4, $water->getFlowDecayPerBlock());
			$costs = [];
			foreach ($targets as $face => $neighbour) {
				$costs[$face] = self::dropDistance($cell, $neighbour, $water, $limit);
				$limit = min($limit, $costs[$face]);
			}
			$min = min($costs);
			$targets = array_intersect_key($targets, array_filter($costs, static fn (int $cost) : bool => $cost === $min));
		}
		foreach ($targets as $next) {
			self::spread($cell, $next, $water, $decay, false);
		}
	}

	private static function dropDistance(Block $origin, Block $first, Water $water, int $limit) : int
	{
		$frontier = [$first];
		$visited = [];
		foreach ([$origin, $first] as $block) {
			$pos = $block->getPosition();
			$visited[World::blockHash($pos->getFloorX(), $pos->getFloorY(), $pos->getFloorZ())] = true;
		}
		for ($distance = 0; $distance <= $limit && $frontier !== []; ++$distance) {
			$next = [];
			foreach ($frontier as $block) {
				if (self::outlet($block, Facing::DOWN, $water) !== null) {
					return $distance;
				}
				if ($distance === $limit) {
					continue;
				}
				foreach (Facing::HORIZONTAL as $face) {
					$other = self::outlet($block, $face, $water);
					if ($other === null) {
						continue;
					}
					$pos = $other->getPosition();
					$hash = World::blockHash($pos->getFloorX(), $pos->getFloorY(), $pos->getFloorZ());
					if (!isset($visited[$hash])) {
						$visited[$hash] = true;
						$next[] = $other;
					}
				}
			}
			$frontier = $next;
		}
		return PHP_INT_MAX;
	}

	private static function incoming(Block $cell, Water $water) : ?Water
	{
		$best = Liquid::MAX_DECAY + 1;
		$sources = 0;
		$falling = false;
		foreach ([Facing::UP, ...Facing::HORIZONTAL] as $face) {
			$other = $cell->getSide($face);
			if (WaterCompatibility::stopsFlow($cell, $face) || WaterCompatibility::stopsFlow($other, Facing::opposite($face))) {
				continue;
			}
			$input = self::at($other);
			if ($input === null || !$input->hasSameTypeId($water)) {
				continue;
			}
			if ($face === Facing::UP) {
				$falling = true;
			} else {
				$best = min($best, $input->isFalling() ? 0 : $input->getDecay());
				$sources += (int) $input->isSource();
			}
		}
		$decay = $best + $water->getFlowDecayPerBlock();
		$required = $water->getMinAdjacentSourcesToFormSource();
		if ($required !== null && $sources >= $required) {
			$below = $cell->getSide(Facing::DOWN);
			$support = self::at($below);
			if ($below->isSolid() || ($support?->isSource() && $support->hasSameTypeId($water)
				&& !WaterCompatibility::stopsFlow($below, Facing::UP))) {
				$decay = 0;
				$falling = false;
			}
		}
		if (!$falling && $decay > Liquid::MAX_DECAY) {
			return null;
		}
		return (clone $water)->setFalling($falling)->setDecay($falling ? 0 : $decay);
	}

	private static function canEnter(Block $target, int $face, ?string $action) : bool
	{
		return match ($action) {
			LiquidTouchAction::POPPED, LiquidTouchAction::BROKEN => $target->getBreakInfo()->isBreakable(),
			LiquidTouchAction::NO_REACTION => WaterCompatibility::acceptsFlow($target, $face),
			null => $target->canBeFlowedInto() && (!$target instanceof Liquid || $target instanceof Water),
			default => false,
		};
	}

	private static function outlet(Block $from, int $face, Water $water) : ?Block
	{
		if (WaterCompatibility::stopsFlow($from, $face)) {
			return null;
		}
		$target = $from->getSide($face);
		if (!self::canEnter($target, Facing::opposite($face), WaterCompatibility::flowAction($target))) {
			return null;
		}
		$existing = self::at($target);
		if ($existing !== null && ($existing->isSource() || !$existing->hasSameTypeId($water))) {
			return null;
		}
		return self::writable($target->getPosition()) ? $target : null;
	}

	private static function spread(Block $cell, Block $target, Water $water, int $decay, bool $falling) : void
	{
		if (self::at($target) !== null || !self::unchanged($cell, $water)) {
			return;
		}
		$pos = $target->getPosition();
		$world = $pos->getWorld();
		$next = (clone $water)->setFalling($falling)->setDecay($decay);
		$event = new BlockSpreadEvent($target, $water, $next);
		$event->call();
		if ($event->isCancelled() || !self::writable($pos) || !$world->getBlock($pos)->isSameState($target)
			|| self::at($target) !== null || !self::unchanged($cell, $water)) {
			return;
		}
		$action = WaterCompatibility::flowAction($target);
		if (!$target instanceof Air && $action !== LiquidTouchAction::NO_REACTION) {
			$removed = $action === LiquidTouchAction::BROKEN ? self::breakWithoutDrops($target) : $world->useBreakOn($pos);
			if (!$removed || !self::writable($pos) || !self::unchanged($cell, $water)) {
				return;
			}
			// A destroyed waterloggable block must leave primary water, not a hidden layer in air.
			$target = $world->getBlock($pos);
			if (!$target instanceof Air) {
				return;
			}
		}
		self::write($target, $next);
	}

	private static function breakWithoutDrops(Block $target) : bool
	{
		$parts = $target->getAffectedBlocks();
		$expected = match (true) {
			$target instanceof TraitBlock => $target->getPartCount(),
			$target instanceof Door, $target instanceof DoublePlant => 2,
			default => 1,
		};
		if (count($parts) !== $expected) {
			return false;
		}
		foreach ($parts as $part) {
			if (!$part->hasSameTypeId($target) || !self::writable($part->getPosition())) {
				return false;
			}
		}
		// Preserve block and tile cleanup. World::useBreakOn also creates item drops.
		foreach ($parts as $part) {
			$pos = $part->getPosition();
			if (!$pos->getWorld()->getBlock($pos)->isSameState($part) || !$part->onBreak(VanillaItems::AIR())) {
				return false;
			}
		}
		return true;
	}

	private static function unchanged(Block $cell, Water $water) : bool
	{
		$pos = $cell->getPosition();
		$current = $pos->getWorld()->getBlock($pos);
		return $current->isSameState($cell) && self::at($current)?->isSameState($water);
	}

	private static function write(Block $cell, ?Water $water) : bool
	{
		$pos = $cell->getPosition();
		$world = $pos->getWorld();
		if (!$cell instanceof Waterloggable) {
			$world->setBlock($pos, $water ?? VanillaBlocks::AIR());
		} else {
			if (!WaterLayer::set($pos, $water)) {
				return false;
			}
			if ($water !== null && $cell instanceof Campfire && $cell->isLit()) {
				$world->setBlock($pos, (clone $cell)->setLit(false));
				$world->addSound($pos, new FireExtinguishSound());
			}
			$world->notifyNeighbourBlockUpdate($pos);
		}
		return true;
	}
}
