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

namespace Nexly\Mappings;

use Nexly\Blocks\BlockMapping;
use pocketmine\block\Block;
use pocketmine\data\bedrock\block\BlockStateData;
use pocketmine\nbt\tag\Tag;
use pocketmine\network\mcpe\protocol\types\BlockPaletteEntry;
use pocketmine\utils\SingletonTrait;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use function array_key_exists;
use function count;

class BlockMappings
{
	use SingletonTrait;

	/** @var array<string, BlockMapping> Mapping of block string IDs to their BlockMapping instances. */
	protected array $mappings = [];
	protected array $entries = [];

	/** @var array<int, array<string, Tag|null>> Indexed by the complete runtime state ID. */
	private array $stateComponents = [];

	/** @var array<int, BlockStateData|null> A type may span several flattened identifiers. */
	private array $customStates = [];

	private function customState(Block $block, int $id) : ?BlockStateData
	{
		if (array_key_exists($id, $this->customStates)) {
			return $this->customStates[$id];
		}
		$serializer = GlobalBlockStateHandlers::getSerializer();
		if (!$serializer->isRegistered($block)) {
			return null;
		}
		$data = $serializer->serializeBlock($block);
		return $this->customStates[$id] = isset($this->mappings[$data->getName()]) ? $data : null;
	}

	public function isCustom(Block $block) : bool
	{
		return $this->mappings !== [] && $this->customState($block, $block->getStateId()) !== null;
	}

	public function nextRuntimeId() : int
	{
		return 10000 + count($this->entries);
	}

	public function getMappings() : array
	{
		return $this->mappings;
	}

	public function setMappings(array $mappings) : void
	{
		$this->mappings = $mappings;
		$this->customStates = [];
		$this->stateComponents = [];
	}

	public function getEntries() : array
	{
		return $this->entries;
	}

	public function setEntries(array $entries) : void
	{
		$this->entries = $entries;
	}

	/**
	 * Registers a new block mapping.
	 */
	public function registerMapping(BlockMapping $mapping) : void
	{
		if (isset($this->mappings[$mapping->getStringId()])) {
			throw new \InvalidArgumentException("Item mapping for " . $mapping->getStringId() . " is already registered");
		}

		$this->stateComponents = [];
		$this->customStates = [];
		$this->mappings[$mapping->getStringId()] = $mapping;
		$this->registerEntry($mapping->getEntry());
	}

	/**
	 * Retrieves the mapping for a given block string ID.
	 */
	public function getMapping(string $stringId) : ?BlockMapping
	{
		return $this->mappings[$stringId] ?? null;
	}

	/** @internal The result is a shared, read-only tag. */
	public function getStateComponent(Block $block, string $name) : ?Tag
	{
		if ($this->mappings === []) {
			return null;
		}
		$id = $block->getStateId();
		if (array_key_exists($name, $this->stateComponents[$id] ?? [])) {
			return $this->stateComponents[$id][$name];
		}
		$data = $this->customState($block, $id);
		if ($data === null) {
			return null;
		}
		$value = $this->mappings[$data->getName()]->resolveComponent($name, $data->getStates());
		$this->stateComponents[$id][$name] = $value;
		return $value;
	}

	/**
	 * Registers a block palette entry.
	 */
	public function registerEntry(BlockPaletteEntry $entry) : void
	{
		$this->entries[] = $entry;
	}
}
