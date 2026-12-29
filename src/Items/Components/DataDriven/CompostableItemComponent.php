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
use function is_finite;
use function round;

/**
 * @since 1.21.60
 */
#[Attribute(Attribute::TARGET_CLASS)]
class CompostableItemComponent extends DataDrivenItemComponent
{
	public function __construct(
		protected float $chance,
	) {
		if (!is_finite($chance) || $chance < 0.01 || $chance > 1.0) {
			throw new \InvalidArgumentException("Composting chance must resolve to a percentage from 1 to 100.");
		}
	}

	/**
	 * The name of the component.
	 */
	public static function getName() : string
	{
		return DataDrivenComponentIds::COMPOSTABLE->getValue();
	}

	/**
	 * Build the NBT tag for this component.
	 */
	public function toNBT() : CompoundTag
	{
		return CompoundTag::create()
			->setTag("composting_chance", new ByteTag((int) round($this->chance * 100)));
	}
}
