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
use pocketmine\nbt\NBT;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\StringTag;
use function array_map;
use function array_values;

#[Attribute(Attribute::TARGET_CLASS)]
class SeedItemComponent extends DataDrivenItemComponent
{
	/**
	 * @param string   $cropResult Namespaced block identifier.
	 * @param string[] $plantAt    Namespaced block identifiers.
	 */
	public function __construct(
		protected string $cropResult,
		protected array $plantAt = [],
		protected bool $plantAtAnySolidSurface = false,
		protected string $plantAtFace = "up",
	) {
	}

	/**
	 * The name of the component.
	 */
	public static function getName() : string
	{
		return DataDrivenComponentIds::SEED->getValue();
	}

	/**
	 * Build the NBT tag for this component.
	 */
	public function toNBT() : CompoundTag
	{
		return CompoundTag::create()
			->setTag("crop_result", new StringTag($this->cropResult))
			->setTag("plant_at", new ListTag(array_map(static fn (string $block) => new StringTag($block), array_values($this->plantAt)), NBT::TAG_String))
			->setTag("plant_at_any_solid_surface", new ByteTag($this->plantAtAnySolidSurface))
			->setTag("plant_at_face", new StringTag($this->plantAtFace));
	}
}
