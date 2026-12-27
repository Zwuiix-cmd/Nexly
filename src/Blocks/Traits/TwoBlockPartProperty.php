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

namespace Nexly\Blocks\Traits;

use pocketmine\block\Door;
use pocketmine\block\DoublePlant;
use pocketmine\data\bedrock\block\BlockStateDeserializeException;
use pocketmine\data\bedrock\block\BlockStateNames;
use pocketmine\data\bedrock\block\convert\BlockStateReader;
use pocketmine\data\bedrock\block\convert\BlockStateWriter;
use pocketmine\data\bedrock\block\convert\property\Property;

/**
 * @implements Property<Door|DoublePlant>
 */
final class TwoBlockPartProperty implements Property
{
	public const NAME = "minecraft:" . TraitStateId::MULTI_BLOCK_PART;

	public function getName() : string
	{
		return self::NAME;
	}

	public static function readPart(BlockStateReader $in) : int
	{
		try {
			$part = $in->readInt(self::NAME);
		} catch (BlockStateDeserializeException $exception) {
			LegacyState::requireMissing($in, self::NAME, $exception);
			// Old Nexly worlds stored a boolean half. Never publish both states in the palette.
			try {
				return (int) $in->readBool(BlockStateNames::UPPER_BLOCK_BIT);
			} catch (BlockStateDeserializeException) {
				throw $exception;
			}
		}
		if ($part !== 0 && $part !== 1) {
			throw $in->badValueException(self::NAME, (string) $part);
		}
		return $part;
	}

	public function deserialize(object $block, BlockStateReader $in) : void
	{
		$block->setTop(self::readPart($in) === 1);
	}

	public function serialize(object $block, BlockStateWriter $out) : void
	{
		$out->writeInt(self::NAME, (int) $block->isTop());
	}
}
