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

namespace Nexly\Blocks\Components;

use Attribute;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;

/**
 * Experimental Bedrock climbable block component (beta format + Upcoming
 * Creator Features).
 */
#[Attribute(Attribute::TARGET_CLASS)]
class ClimbableBlockComponent extends BlockComponent
{
	public function __construct(
		protected bool $canClimb = true,
		protected bool $canHoldPositionWhileSneaking = false,
	) {
	}

	public function getName() : string
	{
		return BlockComponentIds::CLIMBABLE;
	}

	public function toNBT() : CompoundTag
	{
		return CompoundTag::create()
			->setTag("canClimb", new ByteTag($this->canClimb))
			->setTag("canHoldPositionWhileSneaking", new ByteTag($this->canHoldPositionWhileSneaking));
	}
}
