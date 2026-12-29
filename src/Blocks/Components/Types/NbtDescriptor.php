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
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\StringTag;
use function is_bool;
use function is_int;
use function is_string;

class NbtDescriptor
{
	public function __construct(
		protected ?string $name = null,
		protected array $states = [],
		protected ?string $tags = null,
	) {
		if (($name === null || $name === '') && ($tags === null || $tags === '') && $states === []) {
			throw new InvalidArgumentException("A block descriptor must define a name, tags, or states.");
		}
		foreach ($states as $stateName => $value) {
			if (!is_string($stateName) || $stateName === '' || (!is_bool($value) && !is_int($value) && !is_string($value))) {
				throw new InvalidArgumentException("Block descriptor states require non-empty names and string, integer, or boolean values.");
			}
		}
	}

	public static function fromNBT(CompoundTag $nbt) : self
	{
		$name = $nbt->getTag('name');
		$tags = $nbt->getTag('tags');
		$statesTag = $nbt->getTag('states');
		$states = [];
		if ($statesTag !== null) {
			if (!$statesTag instanceof CompoundTag) {
				throw new InvalidArgumentException("Block descriptor states must be a compound tag.");
			}
			foreach ($statesTag as $stateName => $stateValue) {
				$states[$stateName] = match (true) {
					$stateValue instanceof ByteTag => self::decodeByteStateValue($stateValue),
					$stateValue instanceof IntTag => $stateValue->getValue(),
					$stateValue instanceof StringTag => $stateValue->getValue(),
					default => throw new InvalidArgumentException("Unsupported block descriptor state tag type."),
				};
			}
		}
		if (($name !== null && !$name instanceof StringTag) || ($tags !== null && !$tags instanceof StringTag)) {
			throw new InvalidArgumentException("Block descriptor name and tags must be strings.");
		}
		if ($name === null && $tags === null && $states === []) {
			throw new InvalidArgumentException("A block descriptor must define a name, tags, or states.");
		}
		return new self($name?->getValue(), $states, $tags?->getValue());
	}

	private static function decodeByteStateValue(ByteTag $tag) : bool|int
	{
		$value = $tag->getValue();
		return $value === 0 || $value === 1 ? (bool) $value : $value;
	}

	public function toNBT() : CompoundTag
	{
		$nbt = CompoundTag::create();
		if ($this->name !== null) {
			$nbt->setString('name', $this->name);
		}
		if ($this->tags !== null) {
			$nbt->setString('tags', $this->tags);
			$nbt->setTag('tags_version', new IntTag(6));
		}
		if (!empty($this->states)) {
			$states = CompoundTag::create();
			foreach ($this->states as $name => $value) {
				$states->setTag($name, match (true) {
					is_bool($value) => new ByteTag($value),
					is_int($value) => new IntTag($value),
					default => new StringTag($value),
				});
			}
			$nbt->setTag('states', $states);
		}
		return $nbt;
	}
}
