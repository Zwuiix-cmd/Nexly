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

namespace Nexly\Items\Components\Legacy;

use Attribute;
use pocketmine\nbt\tag\IntTag;

/**
 * @since 1.10.0
 */
#[Attribute(Attribute::TARGET_CLASS)]
class MaxStackSizeComponent extends LegacyItemComponent
{
	/**
	 * The name of the component.
	 */
	public static function getName() : string
	{
		return LegacyComponentIds::MAX_STACK_SIZE->getValue();
	}

	public function __construct(
		protected int $size
	) {
		if ($size < 1 || $size > 64) {
			throw new \InvalidArgumentException("Maximum stack size must be between 1 and 64.");
		}
	}

	/**
	 * Get the maximum damage value.
	 */
	public function toNBT() : IntTag
	{
		return new IntTag($this->size);
	}
}
