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

#[Attribute(Attribute::TARGET_CLASS)]
class CameraItemComponent extends DataDrivenItemComponent
{
	public function __construct(
		protected float $blackBarsDuration = 0.2,
		protected float $blackBarsScreenRatio = 0.08,
		protected float $pictureDuration = 1.0,
		protected float $shutterDuration = 0.2,
		protected float $shutterScreenRatio = 0.5,
		protected float $slideAwayDuration = 0.2,
	) {
	}

	/**
	 * The name of the component.
	 */
	public static function getName() : string
	{
		return DataDrivenComponentIds::CAMERA->getValue();
	}

	/**
	 * Build the NBT tag for this component.
	 */
	public function toNBT() : CompoundTag
	{
		return CompoundTag::create()
			->setTag("black_bars_duration", new FloatTag($this->blackBarsDuration))
			->setTag("black_bars_screen_ratio", new FloatTag($this->blackBarsScreenRatio))
			->setTag("picture_duration", new FloatTag($this->pictureDuration))
			->setTag("shutter_duration", new FloatTag($this->shutterDuration))
			->setTag("shutter_screen_ratio", new FloatTag($this->shutterScreenRatio))
			->setTag("slide_away_duration", new FloatTag($this->slideAwayDuration));
	}
}
