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
use pocketmine\block\DetectorRail;
use pocketmine\block\RedstoneComparator;
use pocketmine\entity\Entity;
use pocketmine\item\Item;
use pocketmine\math\Facing;
use pocketmine\player\Player;

final class NexlyDetectorRail extends DetectorRail
{
	use NotifiesConductor {
		onBreak as private breakRail;
	}

	private const RECHECK_TICKS = 20;

	public function hasEntityCollision() : bool
	{
		return true;
	}

	public function onEntityInside(Entity $entity) : bool
	{
		if (!MinecartEntities::isMinecart($entity)) {
			return true;
		}
		$world = $this->position->getWorld();
		$actual = $world->getBlock($this->position);
		if (!$actual instanceof self || !$actual->hasSameTypeId($this)) {
			return false;
		}
		$world->scheduleDelayedBlockUpdate($this->position, $actual->isActivated() ? 1 : 0);
		return $actual->getStateId() === $this->getStateId();
	}

	public function onPostPlace() : void
	{
		RedstoneTiming::forget($this);
		parent::onPostPlace();
		$this->position->getWorld()->scheduleDelayedBlockUpdate($this->position, 0);
	}

	public function onBreak(Item $item, ?Player $player = null, array &$returnedItems = []) : bool
	{
		if (!$this->breakRail($item, $player, $returnedItems)) {
			return false;
		}
		RedstoneTiming::forget($this);
		self::notifyRemoteComparators($this);
		return true;
	}

	public function onNearbyBlockChange() : void
	{
		parent::onNearbyBlockChange();
		$world = $this->position->getWorld();
		$rail = $world->getBlock($this->position);
		if ($rail instanceof self && $rail->hasSameTypeId($this) && $rail->isActivated()) {
			$world->scheduleDelayedBlockUpdate($this->position, 1);
		}
	}

	public function onScheduledUpdate() : void
	{
		$world = $this->position->getWorld();
		$cart = MinecartEntities::onDetector($this);
		if (!$this->isActivated()) {
			RedstoneTiming::forget($this);
		}
		$timer = RedstoneTiming::at($this);
		$activated = $timer->detectorActive($cart !== null, self::RECHECK_TICKS);
		$change = $timer->cartSignalChanged(Power::cartSignal($cart));
		$toggle = $activated !== $this->isActivated();
		if ($toggle) {
			$world->setBlock($this->position, (clone $this)->setActivated($activated));
			$this->notifyConductor();
		} elseif ($change) {
			$world->notifyNeighbourBlockUpdate($this->position);
		}
		if ($change || $toggle) {
			self::notifyRemoteComparators($this);
		}
		if ($activated) {
			// A cart can move away, be exchanged or change inventory before the
			// end of the powered window. Never attach a permanent listener to it.
			$world->scheduleDelayedBlockUpdate($this->position, 1);
		} else {
			RedstoneTiming::forget($this);
		}
	}

	/** @internal The source may already have been replaced by another block. */
	public static function notifyRemoteComparators(Block $source) : void
	{
		foreach (Facing::HORIZONTAL as $face) {
			$solid = $source->getSide($face);
			if (!RedstoneComponents::conducts($solid)) {
				continue;
			}
			$reader = $solid->getSide($face);
			if ($reader instanceof RedstoneComparator && $reader->getFacing() === Facing::opposite($face)) {
				$source->position->getWorld()->notifyNeighbourBlockUpdate($solid->getPosition());
			}
		}
	}
}
