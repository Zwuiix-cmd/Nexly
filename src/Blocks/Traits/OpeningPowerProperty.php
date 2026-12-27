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

use Nexly\Blocks\Vanilla\ManualOpening;
use pocketmine\data\bedrock\block\BlockStateDeserializeException;
use pocketmine\data\bedrock\block\convert\BlockStateReader;
use pocketmine\data\bedrock\block\convert\BlockStateWriter;
use pocketmine\data\bedrock\block\convert\property\Property;

/**
 * @implements Property<ManualOpening>
 */
final class OpeningPowerProperty implements Property
{
	public const NAME = "nexly:powered";

	public function getName() : string
	{
		return self::NAME;
	}

	public static function read(BlockStateReader $in) : bool
	{
		try {
			return $in->readBool(self::NAME);
		} catch (BlockStateDeserializeException $e) {
			LegacyState::requireMissing($in, self::NAME, $e);
			return false;
		}
	}

	public function deserialize(object $block, BlockStateReader $in) : void
	{
		$block->setReceivingPower(self::read($in));
	}

	public function serialize(object $block, BlockStateWriter $out) : void
	{
		$out->writeBool(self::NAME, $block->isReceivingPower());
	}
}
