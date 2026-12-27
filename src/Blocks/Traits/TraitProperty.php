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

use InvalidArgumentException;
use Nexly\Blocks\Vanilla\TraitBlock;
use pocketmine\data\bedrock\block\convert\BlockStateReader;
use pocketmine\data\bedrock\block\convert\BlockStateWriter;
use pocketmine\data\bedrock\block\convert\property\Property;
use function is_bool;
use function is_int;

/**
 * @implements Property<TraitBlock>
 */
final class TraitProperty implements Property
{
	public function __construct(private string $name, private bool|int|string $default) {}

	public function getName() : string
	{
		return $this->name;
	}

	public function deserialize(object $block, BlockStateReader $in) : void
	{
		$value = match (true) {
			is_bool($this->default) => $in->readBool($this->name),
			is_int($this->default) => $in->readInt($this->name),
			default => $in->readString($this->name),
		};
		try {
			$block->setTraitState($this->name, $value);
		} catch (InvalidArgumentException) {
			throw $in->badValueException($this->name, (string) $value);
		}
	}

	public function serialize(object $block, BlockStateWriter $out) : void
	{
		$value = $block->getTraitStates()[$this->name];
		match (true) {
			is_bool($value) => $out->writeBool($this->name, $value),
			is_int($value) => $out->writeInt($this->name, $value),
			default => $out->writeString($this->name, $value),
		};
	}
}
