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

use pocketmine\block\PressurePlate;
use pocketmine\block\WeightedPressurePlate;
use ReflectionProperty;

/**
 * @internal Preserve the prototype's constructor options. PocketMine exposes neither getter.
 */
final class PressurePlateSettings
{
	public static function delay(PressurePlate $plate) : int
	{
		static $field;
		$field ??= new ReflectionProperty(PressurePlate::class, 'deactivationDelayTicks');
		return $field->getValue($plate);
	}

	public static function factor(WeightedPressurePlate $plate) : float
	{
		static $field;
		$field ??= new ReflectionProperty(WeightedPressurePlate::class, 'signalStrengthFactor');
		return $field->getValue($plate);
	}
}
