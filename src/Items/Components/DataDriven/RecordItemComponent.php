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
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\StringTag;
use function is_finite;

/**
 * @since 1.20.10
 */
#[Attribute(Attribute::TARGET_CLASS)]
class RecordItemComponent extends DataDrivenItemComponent
{
	public function __construct(
		protected string $sound,
		protected float $duration = 20.0,
		protected int $signal = 1
	) {
		if (!is_finite($duration) || $duration < 0.0) {
			throw new \InvalidArgumentException("Record duration must be a finite non-negative number of seconds.");
		}
		if ($signal < 1 || $signal > 13) {
			throw new \InvalidArgumentException("Comparator signal must be between 1 and 13.");
		}
	}

	/**
	 * The name of the component.
	 */
	public static function getName() : string
	{
		return DataDrivenComponentIds::RECORD->getValue();
	}

	/**
	 * Build the NBT tag for this component.
	 */
	public function toNBT() : CompoundTag
	{
		return CompoundTag::create()
			->setTag("sound_event", new StringTag($this->sound))
			->setTag("duration", new FloatTag($this->duration))
			->setTag("comparator_signal", new IntTag($this->signal));
	}
}
