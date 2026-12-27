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

namespace Nexly\Blocks\Vanilla;

use pocketmine\block\Block;
use pocketmine\block\GlassPane;
use pocketmine\block\Thin;
use pocketmine\block\Wall;

class NexlyGlassPane extends GlassPane implements Waterloggable
{
	use Waterlogging;
	use UpdatesHorizontalConnections;

	protected function connectsTo(Block $block, int $facing) : bool
	{
		return $block instanceof Thin || $block instanceof Wall || $this->hasConnectingFace($block, $facing);
	}
}
