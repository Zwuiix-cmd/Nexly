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
use function array_search;

class LiquidRule
{
	private int $stopMask = 0;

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
		foreach ($this->stopsLiquidFlowingFromDirection as $face) {
			$index = array_search($face, Face::ALL, true);
			if ($index === false) {
				throw new InvalidArgumentException("Expected a liquid direction from Face::ALL.");
			}
			$this->stopMask |= 1 << $index;
		}
	}

	public function toNBT() : CompoundTag
	{
		$nbt = CompoundTag::create()
			->setTag("canContainLiquid", new ByteTag($this->canContainLiquid))
			->setTag("liquidType", new StringTag($this->liquidType))
			->setTag("onLiquidTouches", new StringTag($this->onLiquidTouches))
			->setTag("stopsLiquidFromDirection", new ByteTag($this->stopMask));
		if ($this->useLiquidClipping !== null) {
			$nbt->setTag("use_liquid_clipping", new ByteTag($this->useLiquidClipping));
		}
		return $nbt;
	}
}
