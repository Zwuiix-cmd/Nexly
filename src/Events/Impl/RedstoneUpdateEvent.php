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

namespace Nexly\Events\Impl;

use Nexly\Events\Event;
use pocketmine\block\Block;

/**
 * A custom consumer was loaded, placed or updated at or above its min_power.
 */
final class RedstoneUpdateEvent extends Event
{
	public function __construct(private Block $block, private int $powerLevel) {}

	public function getBlock() : Block
	{
		return $this->block;
	}

	public function getPowerLevel() : int
	{
		return $this->powerLevel;
	}
}
