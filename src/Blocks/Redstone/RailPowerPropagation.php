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

use pocketmine\block\ActivatorRail;
use pocketmine\block\BaseRail;
use pocketmine\block\PoweredRail;
use pocketmine\block\utils\RailConnectionInfo;
use pocketmine\item\Item;
use pocketmine\math\Facing;
use pocketmine\player\Player;
use function abs;
use function array_reverse;
use function in_array;
use function ksort;

/**
 * @mixin NexlyPoweredRail|NexlyActivatorRail
 */
trait RailPowerPropagation
{
	private const POWER_RANGE = 8;

	public function onPostPlace() : void
	{
		parent::onPostPlace();
		$this->refreshRailPower();
	}

	public function onNearbyBlockChange() : void
	{
		parent::onNearbyBlockChange();
		$this->refreshRailPower();
	}

	public function onBreak(Item $item, ?Player $player = null, array &$returnedItems = []) : bool
	{
		$slopedNeighbours = [];
		foreach ($this->getCurrentShapeConnections() as $connection) {
			$neighbour = self::connectedRail($this, $connection);
			if ($neighbour !== null && $neighbour->getPosition()->y !== $this->position->y) {
				$slopedNeighbours[] = $neighbour->getPosition();
			}
		}
		if (!parent::onBreak($item, $player, $returnedItems)) {
			return false;
		}
		$world = $this->position->getWorld();
		foreach ($slopedNeighbours as $position) {
			// World::setBlock only queues updates for the six cardinal neighbours.
			$world->notifyNeighbourBlockUpdate($position);
		}
		return true;
	}

	private function refreshRailPower() : void
	{
		$world = $this->position->getWorld();
		$origin = $world->getBlock($this->position);
		// Placement may have changed the shape and the support check may have broken the rail.
		if (!($origin instanceof self) || !$origin->hasSameTypeId($this)) {
			return;
		}

		$path = [0 => $origin];
		foreach ($origin->getCurrentShapeConnections() as $index => $connection) {
			$step = $index === 0 ? -1 : 1;
			$rail = $origin;
			// A rail at the edge of the update still needs to see sources within its own power range.
			for ($distance = 1; $distance <= self::POWER_RANGE * 2; ++$distance) {
				$next = self::connectedRail($rail, $connection);
				if ($next === null) {
					break;
				}
				$path[$step * $distance] = $next;
				$back = Facing::opposite($connection & ~RailConnectionInfo::FLAG_ASCEND);
				$connections = RailConnectionInfo::CONNECTIONS[$next->getShape()];
				$connection = ($connections[0] & ~RailConnectionInfo::FLAG_ASCEND) === $back ? $connections[1] : $connections[0];
				$rail = $next;
			}
		}
		ksort($path);
		$inputs = [];
		foreach ($path as $offset => $rail) {
			$inputs[$offset] = Power::input($rail) > 0;
		}
		$powered = [];
		foreach ([$inputs, array_reverse($inputs, true)] as $direction) {
			$source = null;
			foreach ($direction as $offset => $input) {
				if ($input) {
					$source = $offset;
				}
				if ($source !== null && abs($source - $offset) <= self::POWER_RANGE) {
					$powered[$offset] = true;
				}
			}
		}
		foreach ($path as $offset => $rail) {
			$state = isset($powered[$offset]);
			if (abs($offset) > self::POWER_RANGE) {
				continue;
			}
			$changed = $state !== $rail->isPowered();
			if ($changed) {
				$world->setBlock($rail->getPosition(), (clone $rail)->setPowered($state), false);
			}
			// A power transition or a new launch wall can start a dormant cart.
			if ($changed || ($offset === 0 && $state && $rail instanceof PoweredRail)) {
				$world->scheduleDelayedBlockUpdate($rail->getPosition(), 1);
			}
		}
	}

	private static function connectedRail(PoweredRail|ActivatorRail $rail, int $connection) : PoweredRail|ActivatorRail|null
	{
		$direction = $connection & ~RailConnectionInfo::FLAG_ASCEND;
		$back = Facing::opposite($direction);
		$next = $rail->getSide($direction);

		// Match PocketMine's rail endpoint rules, including a lower neighbour that slopes up to this rail.
		if (($connection & RailConnectionInfo::FLAG_ASCEND) !== 0) {
			$next = $next->getSide(Facing::UP);
		} elseif (!($next instanceof BaseRail)) {
			$next = $next->getSide(Facing::DOWN);
			$back |= RailConnectionInfo::FLAG_ASCEND;
		}
		if (
			$next instanceof self &&
			$next->hasSameTypeId($rail) &&
			in_array($back, RailConnectionInfo::CONNECTIONS[$next->getShape()], true)
		) {
			return $next;
		}
		return null;
	}
}
