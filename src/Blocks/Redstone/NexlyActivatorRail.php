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
use pocketmine\entity\Entity;

final class NexlyActivatorRail extends ActivatorRail
{
	use RailPowerPropagation;
	use MinecartRailContact;

	protected function acceptsMinecart(Entity $entity) : bool
	{
		return $entity instanceof MinecartActivatorTarget;
	}

	private function applyMinecartEffect(Entity $entity, int $direction, bool $ascending) : void
	{
		if ($entity instanceof MinecartActivatorTarget) {
			$entity->onNexlyActivatorRail($this, $this->isPowered());
		}
	}
}
