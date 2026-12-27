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

use pocketmine\block\utils\DyeColor;
use function explode;
use function in_array;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strpos;
use function strrpos;
use function strtolower;
use function substr;
use function substr_replace;

class StringsHelper
{
	public static function wood(string $stringId) : array
	{
		if (str_contains($stringId, '_stripped_')) {
			$strippedId = $stringId;
			$unstrippedId = str_replace('_stripped_', '_', $stringId);
			return [$unstrippedId, $strippedId];
		}

		$unstrippedId = $stringId;
		$lastUnderscorePos = strrpos($stringId, '_');
		if ($lastUnderscorePos !== false) {
			$strippedId = substr_replace($stringId, '_stripped_', $lastUnderscorePos, 1);
		} else {
			$strippedId = $stringId . "_stripped";
		}

		return [$unstrippedId, $strippedId];
	}

	public static function furnace(string $stringId) : array
	{
		[$namespace, $name] = explode(':', $stringId, 2);
		if (str_starts_with($name, 'lit_')) {
			$litId = $stringId;
			$unlitId = $namespace . ':' . substr($name, 4);
			return [$unlitId, $litId];
		}

		return [$stringId, $namespace . ':lit_' . $name];
	}

	/** @return array{string, string, string} */
	public static function anvil(string $stringId) : array
	{
		[$namespace, $name] = explode(':', $stringId, 2);
		if ($name === "anvil") {
			return [$stringId, $namespace . ":chipped_anvil", $namespace . ":damaged_anvil"];
		}

		return [$stringId, $stringId . "_chipped", $stringId . "_damaged"];
	}

	public static function recolor(string $stringId, ?DyeColor $from = null, ?DyeColor $to = null) : string
	{
		if ($from !== null && $to !== null) {
			return str_replace(strtolower($from->name), strtolower($to->name), $stringId);
		}

		return $stringId;
	}

	/** @return array{string, string}|null */
	public static function coloredIdParts(string $stringId, DyeColor $color) : ?array
	{
		$colorName = strtolower($color->name);
		$offset = strpos($stringId, ":");
		$position = strrpos($stringId, $colorName, $offset === false ? 0 : $offset + 1);
		if ($position === false || ($position > 0 && !in_array($stringId[$position - 1], [":", "_"], true)) ||
			!in_array($stringId[$position + strlen($colorName)] ?? "", ["", "_"], true)) {
			return null;
		}

		return [
			substr($stringId, 0, $position),
			substr($stringId, $position + strlen($colorName))
		];
	}
}
