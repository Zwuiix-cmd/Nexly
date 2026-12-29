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
use pocketmine\nbt\tag\FloatTag;
use pocketmine\nbt\tag\StringTag;
use function is_finite;

/**
 * @deprecated
 * @since 1.16.100
 */
#[Attribute(Attribute::TARGET_CLASS)]
class ChargeableItemComponent extends DataDrivenItemComponent
{
	public function __construct(
		protected float $movementModifier,
		protected string $onComplete = "",
	) {
		if (!is_finite($movementModifier) || $movementModifier < 0.0 || $movementModifier > 1.0) {
			throw new \InvalidArgumentException("Movement modifier must be between 0.0 and 1.0.");
		}
	}

	/**
	 * The name of the component.
	 */
	public static function getName() : string
	{
		return DataDrivenComponentIds::CHARGEABLE->getValue();
	}

	/**
	 * Build the NBT tag for this component.
	 */
	public function toNBT() : CompoundTag
	{
		return CompoundTag::create()
			->setTag("movement_modifier", new FloatTag($this->movementModifier))
			->setTag("on_complete", new StringTag($this->onComplete));
	}
}
