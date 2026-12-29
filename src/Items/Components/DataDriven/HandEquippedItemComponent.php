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
class HandEquippedItemComponent extends DataDrivenItemComponent
{
	public function __construct(protected bool $value) {
	}

	public static function getName() : string {
		return DataDrivenComponentIds::HAND_EQUIPPED->getValue();
	}

	public function getValue() : bool {
		return $this->value;
	}

	public function toNBT() : CompoundTag {
		return CompoundTag::create()->setTag("value", new ByteTag($this->value));
	}
}
