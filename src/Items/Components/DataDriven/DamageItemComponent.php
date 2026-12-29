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
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\ShortTag;

#[Attribute(Attribute::TARGET_CLASS)]
class DamageItemComponent extends DataDrivenItemComponent
{
	public function __construct(protected int $value) {
		if ($value < 0 || $value > 32767) {
			throw new \InvalidArgumentException("Damage must be between 0 and 32767.");
		}
	}

	public static function getName() : string {
		return DataDrivenComponentIds::DAMAGE->getValue();
	}

	public function toNBT() : CompoundTag {
		return CompoundTag::create()->setTag("value", new ShortTag($this->value));
	}
}
