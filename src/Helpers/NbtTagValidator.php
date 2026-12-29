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

namespace Nexly\Helpers;

use OverflowException;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\FloatTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\Tag;
use function abs;
use function is_finite;

final class NbtTagValidator
{
	private const MAX_FLOAT32 = 3.4028234663852886E38;

	public static function assertFloat32(Tag $tag, string $path = "NBT") : void
	{
		if ($tag instanceof FloatTag) {
			$value = $tag->getValue();
			if (!is_finite($value) || abs($value) > self::MAX_FLOAT32) {
				throw new OverflowException("$path contains a value that cannot be represented as a finite NBT float.");
			}
			return;
		}

		if ($tag instanceof CompoundTag || $tag instanceof ListTag) {
			foreach ($tag->getValue() as $key => $child) {
				self::assertFloat32($child, "$path.$key");
			}
		}
	}
}
