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

namespace Nexly\Items\Components\DataDriven;

use Attribute;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;

#[Attribute(Attribute::TARGET_CLASS)]
class MaxStackSizeItemComponent extends DataDrivenItemComponent
{
	public function __construct(protected int $value) {
		if ($value < 1 || $value > 64) {
			throw new \InvalidArgumentException("Maximum stack size must be between 1 and 64.");
		}
	}

	public static function getName() : string {
		return DataDrivenComponentIds::MAX_STACK_SIZE->getValue();
	}

	public function getValue() : int {
		return $this->value;
	}

	public function toNBT() : CompoundTag {
		return CompoundTag::create()->setTag("value", new ByteTag($this->value));
	}
}
