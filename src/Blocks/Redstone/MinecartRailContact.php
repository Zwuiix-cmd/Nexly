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

use pocketmine\block\utils\RailConnectionInfo;
use pocketmine\entity\Entity;
use pocketmine\math\AxisAlignedBB;
use pocketmine\math\Facing;
use function abs;

/**
 * @mixin NexlyPoweredRail|NexlyActivatorRail
 */
trait MinecartRailContact
{
	public function hasEntityCollision() : bool
	{
		return true;
	}

	public function onEntityInside(Entity $entity) : bool
	{
		if (!MinecartEntities::isMinecart($entity) || !$this->acceptsMinecart($entity)) {
			return true;
		}
		$world = $this->position->getWorld();
		$actual = $world->getBlock($this->position);
		if (!$actual instanceof self || !$actual->hasSameTypeId($this)) {
			return false;
		}
		if ($actual->applyMinecartContact($entity)) {
			$world->scheduleDelayedBlockUpdate($this->position, 1);
		}
		// PocketMine may reuse the block object cached by the entity between movement checks.
		return $actual->getStateId() === $this->getStateId();
	}

	public function onScheduledUpdate() : void
	{
		$world = $this->position->getWorld();
		$bounds = (new AxisAlignedBB(0, -0.25, 0, 1, 1.375, 1))
			->offset($this->position->x, $this->position->y, $this->position->z);
		$needsUpdate = false;
		foreach ($world->getNearbyEntities($bounds) as $entity) {
			if (MinecartEntities::isMinecart($entity) && $this->acceptsMinecart($entity) && $this->applyMinecartContact($entity)) {
				$needsUpdate = true;
			}
		}
		// Activator callbacks continue while occupied. Powered rails can sleep after braking.
		if ($needsUpdate) {
			$world->scheduleDelayedBlockUpdate($this->position, 1);
		}
	}

	protected function acceptsMinecart(Entity $entity) : bool
	{
		return true;
	}

	private function applyMinecartContact(Entity $entity) : bool
	{
		$world = $this->position->getWorld();
		if ($entity->getWorld() !== $world) {
			return false;
		}
		$position = $entity->getPosition();
		$x = $position->x - $this->position->x;
		$z = $position->z - $this->position->z;
		$connection = $this->getCurrentShapeConnections()[1];
		$direction = $connection & ~RailConnectionInfo::FLAG_ASCEND;
		$ascending = ($connection & RailConnectionInfo::FLAG_ASCEND) !== 0;
		[$dx, , $dz] = Facing::OFFSET[$direction];
		$along = $dx !== 0 ? $x : $z;
		$across = $dx !== 0 ? $z : $x;
		$height = 1 / 16;
		if ($ascending) {
			$height += $dx + $dz > 0 ? $along : 1 - $along;
		}
		// A bounding box can overlap neighbouring rails. Use the cart's centre and rail height.
		if ($along < 0 || $along >= 1 || abs($across - 0.5) > 0.35
			|| abs($position->y - $this->position->y - $height) > 0.25) {
			return false;
		}
		if (MinecartEntities::claimRailTick($entity, $world->getServer()->getTick())) {
			$this->applyMinecartEffect($entity, $direction, $ascending);
		}
		return !$entity->isClosed() && !$entity->isFlaggedForDespawn()
			&& ($this instanceof NexlyActivatorRail || $entity->getMotion()->lengthSquared() > 0);
	}
}
