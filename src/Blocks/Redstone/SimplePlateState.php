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

declare(strict_types=1);

namespace Nexly\Blocks\Redstone;

use pocketmine\block\SimplePressurePlate;
use pocketmine\data\runtime\RuntimeDataDescriber;

/**
 * @mixin SimplePressurePlate
 */
trait SimplePlateState
{
	use PressurePlatePower;

	// Preserve every saved palette value, including 15 from older PocketMine saves.
	// An ordinary press writes 1. Its circuit output is always full strength.
	private int $storedSignal = 0;

	protected function describeBlockOnlyState(RuntimeDataDescriber $w) : void
	{
		$w->boundedIntAuto(0, 15, $this->storedSignal);
		$this->pressed = $this->storedSignal !== 0;
	}

	public function getStoredSignal() : int
	{
		return $this->storedSignal;
	}

	public function setStoredSignal(int $value) : self
	{
		if ($value < 0 || $value > 15) {
			throw new \InvalidArgumentException('Plate signal must be between 0 and 15.');
		}
		$this->storedSignal = $value;
		$this->pressed = $value !== 0;
		return $this;
	}

	public function setPressed(bool $pressed) : self
	{
		return $this->setStoredSignal((int) $pressed);
	}
}
