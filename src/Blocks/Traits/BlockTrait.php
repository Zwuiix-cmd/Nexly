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

use InvalidArgumentException;
use Nexly\Blocks\Components\Types\Face;
use Nexly\Blocks\Components\Types\NbtDescriptor;
use Nexly\Helpers\PropertyHelper;
use pocketmine\nbt\NBT;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\StringTag;
use function array_map;
use function array_search;
use function count;
use function in_array;
use function range;
use function strtolower;

class BlockTrait
{
	public function __construct(
		protected string     $id,
		protected TraitState $state,
		protected float      $rotationOffset = 0.0,
		protected ?string    $multiBlockDirection = null,
		protected ?int       $multiBlockParts = null,
		/** @var NbtDescriptor[] */
		protected array      $blocksToCornerWith = []
	) {
		$states = $state->getEnabledTraits();
		if ($states === []) {
			throw new InvalidArgumentException("Block trait '{$id}' must enable at least one state.");
		}
		$allowedStates = match ($id) {
			TraitId::PLACEMENT_DIRECTION => [
				TraitStateId::CARDINAL_DIRECTION,
				TraitStateId::FACING_DIRECTION,
				TraitStateId::CORNER_AND_CARDINAL_DIRECTION,
				TraitStateId::SIXTEEN_WAY_ROTATION,
			],
			TraitId::PLACEMENT_POSITION => [TraitStateId::BLOCK_FACE, TraitStateId::VERTICAL_HALF],
			TraitId::CONNECTION => [TraitStateId::CARDINAL_CONNECTIONS],
			TraitId::MULTI_BLOCK => [TraitStateId::MULTI_BLOCK_PART],
			default => throw new InvalidArgumentException("Unsupported block trait '{$id}'."),
		};
		foreach ($states as $enabledState) {
			if (!in_array($enabledState, $allowedStates, true)) {
				throw new InvalidArgumentException("State '{$enabledState}' is not valid for block trait '{$id}'.");
			}
		}
		if ($blocksToCornerWith !== [] && ($id !== TraitId::PLACEMENT_DIRECTION || !in_array(TraitStateId::CORNER_AND_CARDINAL_DIRECTION, $states, true))) {
			throw new InvalidArgumentException("blocks_to_corner_with requires placement_direction with corner_and_cardinal_direction enabled.");
		}
		foreach ($blocksToCornerWith as $descriptor) {
			if (!$descriptor instanceof NbtDescriptor) {
				throw new InvalidArgumentException("blocks_to_corner_with entries must be NbtDescriptor instances.");
			}
		}
		if ($id !== TraitId::MULTI_BLOCK && ($multiBlockParts !== null || $multiBlockDirection !== null)) {
			throw new InvalidArgumentException("Multi-block properties are only allowed on the MULTI_BLOCK trait.");
		}
		if ($id === TraitId::PLACEMENT_DIRECTION) {
			if (!in_array($rotationOffset, [0.0, 90.0, 180.0, 270.0], true)) {
				throw new InvalidArgumentException("y_rotation_offset must be exactly 0.0, 90.0, 180.0, or 270.0 degrees.");
			}
		} elseif ($id === TraitId::MULTI_BLOCK) {
			$parts = $multiBlockParts ?? 2;
			if ($parts < 2 || $parts > 4) {
				throw new InvalidArgumentException("minecraft:multi_block.parts must be an integer in [2, 4]");
			}

			$direction = strtolower($multiBlockDirection ?? Face::UP);
			if (!in_array($direction, Face::ALL, true)) {
				throw new InvalidArgumentException("Invalid value for 'direction' in multi_block trait.");
			}

			$states = $state->getEnabledTraits();
			if (count($states) !== 1 || $states[0] !== TraitStateId::MULTI_BLOCK_PART) {
				throw new InvalidArgumentException('"minecraft:multi_block" trait requires exactly one enabled_state: multi_block_part.');
			}
			$this->multiBlockDirection = $direction;
		}
		if ($id !== TraitId::PLACEMENT_DIRECTION && $rotationOffset !== 0.0) {
			throw new InvalidArgumentException("y_rotation_offset is only supported by minecraft:placement_direction.");
		}
	}

	public function getId() : string
	{
		return $this->id;
	}

	public function getState() : TraitState
	{
		return $this->state;
	}

	public function getRotationOffset() : float
	{
		return $this->rotationOffset;
	}

	public function getMultiBlockDirection() : ?string
	{
		return $this->multiBlockDirection;
	}

	public function getMultiBlockParts() : ?int
	{
		return $this->multiBlockParts;
	}

	/** @return NbtDescriptor[] */
	public function getBlocksToCornerWith() : array
	{
		return $this->blocksToCornerWith;
	}

	/** @return array<string, list<bool|int|string>> */
	public function getProvidedStateValues() : array
	{
		$properties = [];
		foreach ($this->state->getEnabledTraits() as $enabledState) {
			$definitions = match ($enabledState) {
				TraitStateId::CARDINAL_DIRECTION => [["minecraft:cardinal_direction", PropertyHelper::MC_CARDINAL_DIRECTION]],
				TraitStateId::FACING_DIRECTION => [["minecraft:facing_direction", Face::ALL]],
				TraitStateId::CORNER_AND_CARDINAL_DIRECTION => [
					["minecraft:cardinal_direction", PropertyHelper::MC_CARDINAL_DIRECTION],
					["minecraft:corner", PropertyHelper::MC_CORNER],
				],
				TraitStateId::SIXTEEN_WAY_ROTATION => [["minecraft:sixteen_way_rotation", range(0, 15)]],
				TraitStateId::BLOCK_FACE => [["minecraft:block_face", Face::ALL]],
				TraitStateId::VERTICAL_HALF => [["minecraft:vertical_half", ["bottom", "top"]]],
				TraitStateId::CARDINAL_CONNECTIONS => [
					["minecraft:connection_north", PropertyHelper::BOOL],
					["minecraft:connection_south", PropertyHelper::BOOL],
					["minecraft:connection_east", PropertyHelper::BOOL],
					["minecraft:connection_west", PropertyHelper::BOOL],
				],
				TraitStateId::MULTI_BLOCK_PART => [["minecraft:multi_block_part", range(0, ($this->multiBlockParts ?? 2) - 1)]],
				default => throw new InvalidArgumentException("No property mapping exists for trait state '{$enabledState}'."),
			};
			foreach ($definitions as [$name, $values]) {
				$properties[$name] = $values;
			}
		}
		return $properties;
	}

	public static function fromNBT(string $id, CompoundTag $nbt) : self
	{
		$rotationOffset = 0.0;
		$multiBlockDirection = null;
		$multiBlockParts = null;
		$enabledStatesTag = $nbt->getTag("enabled_states");
		if ($enabledStatesTag === null) {
			throw new InvalidArgumentException("Block traits require an enabled_states compound.");
		}

		if ($id === TraitId::PLACEMENT_DIRECTION) {
			$rotationOffset = $nbt->getFloat("y_rotation_offset", 0.0);
		} elseif ($id === TraitId::MULTI_BLOCK) {
			$dirTag = $nbt->getTag("direction");
			if ($dirTag instanceof StringTag) {
				$multiBlockDirection = $dirTag->getValue();
			} elseif ($dirTag instanceof ByteTag) {
				$multiBlockDirection = Face::ALL[$dirTag->getValue()] ?? throw new InvalidArgumentException("Invalid byte direction for minecraft:multi_block.");
			} elseif ($dirTag !== null) {
				throw new InvalidArgumentException("minecraft:multi_block.direction must be a byte direction.");
			}

			$partsTag = $nbt->getTag("part_count") ?? $nbt->getTag("parts");
			if ($partsTag instanceof ByteTag || $partsTag instanceof IntTag) {
				$multiBlockParts = $partsTag->getValue();
			} elseif ($partsTag !== null) {
				throw new InvalidArgumentException("minecraft:multi_block part count must be an integer.");
			}
		}
		$blocksToCornerWith = [];
		if ($id === TraitId::PLACEMENT_DIRECTION) {
			$descriptorsTag = $nbt->getTag('blocks_to_corner_with');
			if ($descriptorsTag !== null) {
				if (!$descriptorsTag instanceof ListTag || $descriptorsTag->getTagType() !== NBT::TAG_Compound) {
					throw new InvalidArgumentException("blocks_to_corner_with must be a list of compounds.");
				}
				foreach ($descriptorsTag as $descriptorTag) {
					if (!$descriptorTag instanceof CompoundTag) {
						throw new InvalidArgumentException("blocks_to_corner_with entries must be compounds.");
					}
					$blocksToCornerWith[] = NbtDescriptor::fromNBT($descriptorTag);
				}
			}
		}

		$state = $id === TraitId::MULTI_BLOCK && $enabledStatesTag instanceof CompoundTag && $enabledStatesTag->getTag("multi_block") !== null
			? new TraitState(TraitStateId::MULTI_BLOCK_PART)
			: TraitState::fromNBT($enabledStatesTag);

		return new self(
			id: $id,
			state: $state,
			rotationOffset: $rotationOffset,
			multiBlockDirection: $multiBlockDirection,
			multiBlockParts: $multiBlockParts,
			blocksToCornerWith: $blocksToCornerWith
		);
	}

	public function toNBT() : CompoundTag
	{
		$nbt = CompoundTag::create()
			->setTag("enabled_states", $this->state->toNBT())
			->setTag("name", new StringTag($this->id));

		if ($this->id === TraitId::PLACEMENT_DIRECTION) {
			$nbt->setFloat("y_rotation_offset", $this->rotationOffset);
			if ($this->blocksToCornerWith !== []) {
				$nbt->setTag("blocks_to_corner_with", new ListTag(array_map(fn (NbtDescriptor $descriptor) => $descriptor->toNBT(), $this->blocksToCornerWith), NBT::TAG_Compound));
			}
		} elseif ($this->id === TraitId::MULTI_BLOCK) {
			$enabledStates = CompoundTag::create()->setByte("multi_block", 1);
			$direction = array_search($this->multiBlockDirection ?? Face::UP, Face::ALL, true);
			if ($direction === false) {
				throw new InvalidArgumentException("Invalid direction for minecraft:multi_block.");
			}
			$nbt
				->setTag("enabled_states", $enabledStates)
				->setByte("direction", $direction)
				->setByte("part_count", $this->multiBlockParts ?? 2);
		}
		return $nbt;
	}
}
