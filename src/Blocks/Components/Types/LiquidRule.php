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

namespace Nexly\Blocks\Components\Types;

use InvalidArgumentException;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\StringTag;

class LiquidRule
{
	/**
	 * @param array<string> $stopsLiquidFlowingFromDirection
	 */
	public function __construct(
		protected bool              $canContainLiquid,
		protected string            $liquidType = LiquidType::WATER,
		protected string            $onLiquidTouches = LiquidTouchAction::BLOCKING,
		protected array             $stopsLiquidFlowingFromDirection = [],
		protected ?bool             $useLiquidClipping = null,
	) {
		if ($this->stopsLiquidFlowingFromDirection !== []) {
			throw new InvalidArgumentException("Directional liquid flow flags are not yet mapped to the Bedrock network bitmask.");
		}
	}

	public function toNBT() : CompoundTag
	{
		$nbt = CompoundTag::create()
			->setTag("canContainLiquid", new ByteTag($this->canContainLiquid))
			->setTag("liquidType", new StringTag($this->liquidType))
			->setTag("onLiquidTouches", new StringTag($this->onLiquidTouches))
			->setTag("stopsLiquidFromDirection", new ByteTag(0));
		if ($this->useLiquidClipping !== null) {
			$nbt->setTag("use_liquid_clipping", new ByteTag($this->useLiquidClipping));
		}
		return $nbt;
	}
}
