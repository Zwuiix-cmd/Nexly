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

namespace Nexly\Blocks\Traits;

use pocketmine\data\bedrock\block\BlockStateDeserializeException;
use pocketmine\data\bedrock\block\convert\BlockStateReader;

/**
 * @internal
 */
final class LegacyState
{
	public static function requireMissing(BlockStateReader $reader, string $key, BlockStateDeserializeException $error) : void
	{
		// The reader exposes no hasState(). Compare with its own missing-tag error
		// so a corrupt current property can never be masked by a valid legacy one.
		if ($error->getMessage() !== $reader->missingOrWrongTypeException($key, null)->getMessage()) {
			throw $error;
		}
	}
}
