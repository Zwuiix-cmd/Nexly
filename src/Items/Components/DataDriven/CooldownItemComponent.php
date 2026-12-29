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
use Nexly\Items\Components\DataDriven\Types\CooldownActionType;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\FloatTag;
use pocketmine\nbt\tag\StringTag;
use function is_finite;

/**
 * @since 1.20.10
 */
#[Attribute(Attribute::TARGET_CLASS)]
class CooldownItemComponent extends DataDrivenItemComponent
{
	public function __construct(
		protected float $duration,
		protected string $category = "",
		protected ?CooldownActionType $type = null
	) {
		if (!is_finite($duration) || $duration < 0.0) {
			throw new \InvalidArgumentException("Cooldown duration must be a finite non-negative number of seconds.");
		}
	}

	/**
	 * The name of the component.
	 */
	public static function getName() : string
	{
		return DataDrivenComponentIds::COOLDOWN->getValue();
	}

	/**
	 * Build the NBT tag for this component.
	 */
	public function toNBT() : CompoundTag
	{
		$nbt = CompoundTag::create()
			->setTag("duration", new FloatTag($this->duration))
			->setTag("category", new StringTag($this->category));

		if ($this->type !== null) {
			$nbt->setTag("type", new StringTag($this->type->getValue()));
		}

		return $nbt;
	}
}
