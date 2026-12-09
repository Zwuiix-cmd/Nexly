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

namespace Nexly\Blocks;

use pocketmine\data\bedrock\block\BlockTypeNames;
use pocketmine\nbt\LittleEndianNbtSerializer;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\TreeRoot;
use pocketmine\network\mcpe\convert\BlockStateDictionaryEntry;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\utils\AssumptionFailedError;
use pocketmine\utils\SingletonTrait;
use pocketmine\utils\Utils;
use ReflectionProperty;
use function array_values;
use function count;
use function hash;
use function hexdec;
use function intval;
use function ksort;

class BlockPalette
{
	use SingletonTrait;

	/** @var BlockStateDictionaryEntry[] */
	protected array $states = [];

	public function __construct()
	{
	}

	/**
	 * @return BlockStateDictionaryEntry[]
	 */
	public function getStates() : array
	{
		return $this->states;
	}

	/**
	 * Inserts the provided state in to the correct position of the palette.
	 */
	public function insertState(BlockStateDictionaryEntry $entry) : void
	{
		if (($name = $entry->getStateName()) === "") {
			throw new \RuntimeException("Block state must contain a StringTag called 'name'");
		}
		$this->states[] = $entry;
	}

	/**
	 * Inserts the provided state in to the correct position of the palette.
	 */
	public function insertStates(array $entries) : void
	{
		foreach ($entries as $entry) {
			if (($entry->getStateName()) === "") {
				throw new \RuntimeException("Block state must contain a StringTag called 'name'");
			}
		}

		foreach ($entries as $entry) {
			$this->states[] = $entry;
		}
	}

	public static function fnv1a32Nbt(CompoundTag $tag) : int
	{
		if ($tag->getString("name", "") === "minecraft:unknown") {
			return -2;
		}

		$nbtStream = new LittleEndianNbtSerializer();
		$binaryNBT = $nbtStream->write(new TreeRoot($tag));

		return self::fnv1a32($binaryNBT);
	}

	protected static function fnv1a32(string $str) : int
	{
		$hashHex = hash('fnv1a32', $str);
		$hashInt = intval(hexdec($hashHex));
		if ($hashInt > 0x7FFFFFFF) {
			$hashInt -= 0x100000000;
		}

		return $hashInt;
	}

	/**
	 * Sorts the states using PocketMine's Bedrock network ID hashes.
	 */
	protected function sort(array $states, ?array &$sortedStates, ?array &$stateDataToStateIdLookup) : void
	{
		if ($stateDataToStateIdLookup === null) {
			$stateDataToStateIdLookup = [];
		}
		if ($sortedStates === null) {
			$sortedStates = [];
		}

		foreach ($states as $name => $blockStates) {
			$numberState = count($blockStates);

			foreach ($blockStates as $blockState) {
				$stateId = $blockState->getNetworkIdHash();
				if ($numberState === 1) {
					$stateDataToStateIdLookup[$name] = $stateId;
				} else {
					$stateDataToStateIdLookup[$name][$blockState->getRawStateProperties()] = $stateId;
				}

				if (isset($sortedStates[$stateId])) {
					$existingState = $sortedStates[$stateId];
					throw new \InvalidArgumentException(
						"Blockstate network ID collision between {$existingState->getStateName()} and {$blockState->getStateName()} ($stateId)"
					);
				}
				$sortedStates[$stateId] = $blockState;
			}
		}
	}

	/**
	 * Sorts the block palette to match the order of the Java edition.
	 */
	public function apply() : void
	{
		$translator = $instance = TypeConverter::getInstance()->getBlockTranslator();
		$dictionary = $instance->getBlockStateDictionary();
		$networkIdsAreHashes = $dictionary->useBlockNetworkIdsHashes();

		$bedrockKnownStates = new ReflectionProperty($dictionary, "states");
		$stateDataToStateIdLookup = new ReflectionProperty($dictionary, "stateDataToStateIdLookup");
		$idMetaToStateIdLookupCache = new ReflectionProperty($dictionary, "idMetaToStateIdLookupCache");
		$fallbackStateId = new ReflectionProperty($instance, "fallbackStateId");
		$networkIdCache = new ReflectionProperty($instance, "networkIdCache");
		$sortedStates = [];
		$stateDataToStateIdLookupValue = [];
		$uniqueStates = [];
		$seenStates = [];
		foreach ([...array_values($dictionary->getStates()), ...$this->getStates()] as $state) {
			$key = $state->getStateName() . "\0" . $state->getRawStateProperties();
			if (isset($seenStates[$key])) {
				continue;
			}
			$seenStates[$key] = true;
			$uniqueStates[] = $state;
		}

		if ($networkIdsAreHashes) {
			$states = [];
			foreach ($uniqueStates as $state) {
				$states[$state->getStateName()][] = $state;
			}
			$this->sort($states, $sortedStates, $stateDataToStateIdLookupValue);
		} else {
			// With sequential network IDs, keep the canonical palette order intact and append custom states.
			$stateCounts = [];
			foreach ($uniqueStates as $state) {
				$stateCounts[$state->getStateName()] = ($stateCounts[$state->getStateName()] ?? 0) + 1;
			}
			foreach ($uniqueStates as $stateId => $state) {
				$sortedStates[$stateId] = $state;
				$name = $state->getStateName();
				if ($stateCounts[$name] === 1) {
					$stateDataToStateIdLookupValue[$name] = $stateId;
				} else {
					$stateDataToStateIdLookupValue[$name][$state->getRawStateProperties()] = $stateId;
				}
			}
		}
		$dictionary = $translator->getBlockStateDictionary();
		$bedrockKnownStates->setValue($dictionary, $sortedStates);
		$stateDataToStateIdLookup->setValue($dictionary, $stateDataToStateIdLookupValue);
		$idMetaToStateIdLookupCache->setValue($dictionary, null); //set this to null so pm can create a new cache
		$networkIdCache->setValue($translator, []); //set this to empty-array so pm can create a new cache
		$fallbackStateId->setValue(
			$translator,
			$stateDataToStateIdLookupValue[BlockTypeNames::INFO_UPDATE] ??
			throw new AssumptionFailedError(BlockTypeNames::INFO_UPDATE . " should always exist")
		);
	}
}
