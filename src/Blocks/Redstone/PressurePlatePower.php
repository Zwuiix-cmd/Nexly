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

use pocketmine\block\PressurePlate;
use pocketmine\block\StonePressurePlate;
use pocketmine\entity\Entity;
use pocketmine\entity\Living;
use pocketmine\event\block\PressurePlateUpdateEvent;
use pocketmine\item\Item;
use pocketmine\network\mcpe\protocol\types\entity\EntityIds;
use pocketmine\player\Player;
use pocketmine\world\sound\PressurePlateActivateSound;
use pocketmine\world\sound\PressurePlateDeactivateSound;
use function array_filter;
use function max;

/**
 * @mixin PressurePlate
 */
trait PressurePlatePower
{
	use NotifiesConductor {
		onBreak as private breakPlate;
	}

	private function detects(Entity $entity) : bool
	{
		if ($entity->isClosed() || $entity->isFlaggedForDespawn() || !$entity->isAlive()
			|| ($entity instanceof Player && $entity->isSpectator())) {
			return false;
		}
		return !$this instanceof StonePressurePlate || $entity instanceof Living
			|| $entity::getNetworkTypeId() === EntityIds::ARMOR_STAND;
	}

	public function onEntityInside(Entity $entity) : bool
	{
		if (!$this->detects($entity) || !$entity->getBoundingBox()->intersectsWith($this->getActivationBox())) {
			return true;
		}
		// Entity collision caches can retain the previous plate for one tick.
		if (!$this->position->getWorld()->getBlock($this->position)->isSameState($this)) {
			return false;
		}
		return parent::onEntityInside($entity);
	}

	public function onPostPlace() : void
	{
		RedstoneTiming::forget($this);
		parent::onPostPlace();
		$this->position->getWorld()->scheduleDelayedBlockUpdate($this->position, 0);
	}

	public function onBreak(Item $item, ?Player $player = null, array &$returnedItems = []) : bool
	{
		if (!$this->breakPlate($item, $player, $returnedItems)) {
			return false;
		}
		RedstoneTiming::forget($this);
		return true;
	}

	public function onNearbyBlockChange() : void
	{
		parent::onNearbyBlockChange();
		if ($this->hasOutputSignal() && $this->position->getWorld()->getBlock($this->position)->isSameState($this)) {
			// A plugin may write an already pressed plate without calling onPostPlace().
			if (RedstoneTiming::at($this)->schedule($this, max(1, PressurePlateSettings::delay($this)))) {
				$this->notifyConductor();
			}
		}
	}

	public function onScheduledUpdate() : void
	{
		$world = $this->position->getWorld();
		if (!$world->getBlock($this->position)->isSameState($this)) {
			return;
		}
		$wasActive = $this->hasOutputSignal();
		if ($wasActive && !RedstoneTiming::at($this)->consume($this)) {
			return;
		}
		$entities = array_filter($world->getNearbyEntities($this->getActivationBox()), $this->detects(...));
		if (!$wasActive && $entities === []) {
			return;
		}

		// Keep the prototype's binary or weighted calculation and the PocketMine event.
		[$next] = $this->calculatePlateState($entities);
		if (PressurePlateUpdateEvent::hasHandlers()) {
			$event = new PressurePlateUpdateEvent(clone $this, clone $next, $entities);
			$event->call();
			if (!$world->getBlock($this->position)->isSameState($this)) {
				return;
			}
			$next = $event->isCancelled() ? $this : $event->getNewState();
		}

		$active = $next->hasOutputSignal();
		if (!$this->isSameState($next)) {
			$world->setBlock($this->position, $next);
			$placed = $world->getBlock($this->position);
			if (!$placed->isSameState($next)) {
				return;
			}
			$this->notifyConductor();
			if ($wasActive !== $active) {
				$world->addSound($this->position, $active ? new PressurePlateActivateSound($this) : new PressurePlateDeactivateSound($this));
			}
		}
		// A cancelled release must leave the plate scheduled so it can recover.
		if ($active) {
			RedstoneTiming::at($this)->schedule($placed ?? $this, max(1, PressurePlateSettings::delay($this)));
		} else {
			RedstoneTiming::forget($this);
		}
	}
}
