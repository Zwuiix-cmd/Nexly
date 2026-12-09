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

use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\Tag;
use function array_unique;
use function array_values;
use function in_array;
use function str_starts_with;
use function str_contains;
use function substr;

class TraitState
{
	/** @var string[] */
	protected array $enabledTraits;

	public function __construct(string ...$states)
	{
		$normalizedStates = [];
		foreach ($states as $state) {
			if (str_starts_with($state, 'minecraft:')) {
				$state = substr($state, 10);
			} elseif (str_contains($state, ':')) {
				throw new \InvalidArgumentException("Trait state identifiers must use the minecraft namespace.");
			}
			if ($state === '') {
				throw new \InvalidArgumentException("Trait state identifiers cannot be empty.");
			}
			$normalizedStates[] = $state;
		}
		$this->enabledTraits = array_values(array_unique($normalizedStates));

		$hasSixteenWayRotation = in_array(TraitStateId::SIXTEEN_WAY_ROTATION, $this->enabledTraits, true);
		$hasCornerAndCardinal = in_array(TraitStateId::CORNER_AND_CARDINAL_DIRECTION, $this->enabledTraits, true);
		if ($hasSixteenWayRotation && ($this->isCardinal() || $this->isFacing() || $hasCornerAndCardinal)) {
			throw new \InvalidArgumentException("sixteen_way_rotation cannot be combined with cardinal_direction, facing_direction, or corner_and_cardinal_direction.");
		}
		if ($hasCornerAndCardinal && $this->isCardinal()) {
			throw new \InvalidArgumentException("corner_and_cardinal_direction already provides cardinal_direction; do not enable both.");
		}
	}

	/**
	 * @return string[]
	 */
	public function getEnabledTraits() : array
	{
		return $this->enabledTraits;
	}

	public function isCardinal() : bool
	{
		return in_array(TraitStateId::CARDINAL_DIRECTION, $this->enabledTraits, true);
	}

	public function isFacing() : bool
	{
		return in_array(TraitStateId::FACING_DIRECTION, $this->enabledTraits, true);
	}

	public function getNames() : array
	{
		$names = [];
		foreach ($this->enabledTraits as $stateValue) {
			if ($stateValue === TraitStateId::CORNER_AND_CARDINAL_DIRECTION) {
				$names[] = 'minecraft:corner';
				$names[] = 'minecraft:cardinal_direction';
			} elseif ($stateValue === TraitStateId::CARDINAL_CONNECTIONS) {
				$names[] = 'minecraft:connection_north';
				$names[] = 'minecraft:connection_south';
				$names[] = 'minecraft:connection_east';
				$names[] = 'minecraft:connection_west';
			} else {
				$names[] = 'minecraft:' . $stateValue;
			}
		}
		return array_values(array_unique($names));
	}

	/**
	 * @param CompoundTag $nbt
	 */
	public static function fromNBT(Tag $nbt) : self
	{
		if (!$nbt instanceof CompoundTag) {
			throw new \InvalidArgumentException("Trait enabled_states must be a compound of byte flags.");
		}
		$rawNames = [];
		foreach ($nbt as $name => $tag) {
			if (!$tag instanceof ByteTag) {
				throw new \InvalidArgumentException("Trait enabled_states must contain only byte flags.");
			}
			if ($tag->getValue() !== 0 && $tag->getValue() !== false) {
				$rawNames[] = $name;
			}
		}

		$hasCorner = in_array('corner', $rawNames, true) || in_array('minecraft:corner', $rawNames, true);
		$hasCardinal = in_array('cardinal_direction', $rawNames, true) || in_array('minecraft:cardinal_direction', $rawNames, true);

		$states = [];
		foreach ($rawNames as $rawName) {
			if ($rawName === 'corner' || $rawName === 'minecraft:corner') {
				continue;
			}
			if (($rawName === 'cardinal_direction' || $rawName === 'minecraft:cardinal_direction') && $hasCorner) {
				$states[] = TraitStateId::CORNER_AND_CARDINAL_DIRECTION;
				continue;
			}

			$states[] = $rawName;
		}

		return new self(...$states);
	}

	public function toNBT() : CompoundTag
	{
		$enabledStates = CompoundTag::create();
		foreach ($this->getEnabledTraits() as $name) {
			$enabledStates->setByte($name, 1);
		}
		return $enabledStates;
	}
}
