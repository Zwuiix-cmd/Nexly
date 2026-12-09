<?php

namespace Nexly\Helpers;

use OverflowException;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\FloatTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\Tag;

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
