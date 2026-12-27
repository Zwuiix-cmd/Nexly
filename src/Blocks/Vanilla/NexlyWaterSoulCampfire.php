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

use pocketmine\block\SoulCampfire;

final class NexlyWaterSoulCampfire extends SoulCampfire implements Waterloggable
{
	use Waterlogging;
	public function onNearbyBlockChange() : void
	{
		parent::onNearbyBlockChange();
		WaterCompatibility::extinguishCampfire($this);
	}
}
