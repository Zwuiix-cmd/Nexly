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
use pocketmine\item\Item;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\FloatTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\network\mcpe\convert\TypeConverter;
use function is_finite;

/**
 * @since 1.20.30
 */
#[Attribute(Attribute::TARGET_CLASS)]
class FoodItemComponent extends DataDrivenItemComponent
{
	public function __construct(
		protected int               $nutrition,
		protected float             $saturationModifier,
		protected bool              $canAlwaysEat = false,
		protected string            $usingConvertsTo = "",
	) {
		if ($nutrition < 0 || !is_finite($saturationModifier) || $saturationModifier < 0.0) {
			throw new \InvalidArgumentException("Food nutrition and saturation must be non-negative, and saturation must be finite.");
		}
	}

	/**
	 * The name of the component.
	 */
	public static function getName() : string
	{
		return DataDrivenComponentIds::FOOD->getValue();
	}

	/**
	 * Set the item that this food converts to when used.
	 */
	public function setUsingConvertsTo(Item $item) : void
	{
		[$rId] = ($converter = TypeConverter::getInstance())->getItemTranslator()->toNetworkId($item);
		if ($rId == null) {
			throw new \InvalidArgumentException("Item does not have a valid network ID");
		}

		$this->usingConvertsTo = $converter->getItemTypeDictionary()->fromIntId($rId);
	}

	/** Serialize the fields supported by the current data-driven food component. */
	public function toNBT() : CompoundTag
	{
		$nbt = CompoundTag::create()
			->setTag("nutrition", new IntTag($this->nutrition))
			->setTag("saturation_modifier", new FloatTag($this->saturationModifier))
			->setTag("can_always_eat", new ByteTag($this->canAlwaysEat));

		// Bedrock's data-driven item registry uses an empty compound for the
		// default (no conversion), and a string identifier when a residue exists.
		$nbt->setTag("using_converts_to", $this->usingConvertsTo === "" ? CompoundTag::create() : new StringTag($this->usingConvertsTo));
		return $nbt;
	}
}
