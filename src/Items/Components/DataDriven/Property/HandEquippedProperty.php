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

namespace Nexly\Items\Components\DataDriven\Property;

use Attribute;
use pocketmine\nbt\tag\ByteTag;

/**
 * @since 1.20.30
 */
#[Attribute(Attribute::TARGET_CLASS)]
class HandEquippedProperty extends PropertyItemComponent
{
	public function __construct(
		protected bool $value
	) {
	}

	/**
	 * The name of the component.
	 */
	public static function getName() : string
	{
		return PropertyComponentIds::HAND_EQUIPPED->getValue();
	}

	public function getValue() : bool
	{
		return $this->value;
	}

	public function toNBT() : ByteTag
	{
		return new ByteTag($this->value);
	}
}
