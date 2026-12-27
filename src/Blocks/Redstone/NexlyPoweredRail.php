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
use pocketmine\block\PoweredRail;
use pocketmine\entity\Entity;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use function abs;
use function min;

final class NexlyPoweredRail extends PoweredRail
{
	use RailPowerPropagation;
	use MinecartRailContact;

	private const MAX_SPEED = 0.4;
	private const BOOST = 0.06;
	private const BOOST_THRESHOLD = 0.01;
	private const START_SPEED = 0.02;
	private const BRAKE_THRESHOLD = 0.03;
	private const BRAKE_FACTOR = 0.5;

	private function applyMinecartEffect(Entity $entity, int $direction, bool $ascending) : void
	{
		[$dx, , $dz] = Facing::OFFSET[$direction];
		$motion = $entity->getMotion();
		$speed = $motion->x * $dx + $motion->z * $dz;
		$magnitude = abs($speed);
		if (!$this->isPowered()) {
			$speed = $magnitude < self::BRAKE_THRESHOLD ? 0.0 : $speed * self::BRAKE_FACTOR;
		} elseif ($magnitude > self::BOOST_THRESHOLD) {
			if ($magnitude < self::MAX_SPEED) {
				$speed = ($speed < 0 ? -1 : 1) * min(self::MAX_SPEED, $magnitude + self::BOOST);
			}
		} elseif ($ascending) {
			$speed = -self::START_SPEED;
		} else {
			$ahead = self::isLaunchWall($this->getSide($direction));
			$behind = self::isLaunchWall($this->getSide(Facing::opposite($direction)));
			if ($ahead !== $behind) {
				$speed = $ahead ? -self::START_SPEED : self::START_SPEED;
			}
		}
		$next = new Vector3($speed * $dx, $ascending ? $speed : 0, $speed * $dz);
		if (!$next->equals($motion) && $entity->setMotion($next) && !$entity->isClosed() && !$entity->isFlaggedForDespawn()) {
			// setMotion() alone does not put a dormant, grounded entity back in the world's tick queue.
			$entity->scheduleUpdate();
		}
	}

	private static function isLaunchWall(Block $block) : bool
	{
		return !$block->isTransparent() && $block->isFullCube();
	}
}
