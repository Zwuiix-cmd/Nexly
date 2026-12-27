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

use Nexly\Blocks\Permutations\StateCondition;
use pocketmine\block\Block;
use pocketmine\nbt\tag\Tag;
use pocketmine\network\mcpe\protocol\types\BlockPaletteEntry;
use function array_reverse;

class BlockMapping
{
	/** @var array<string, list<array{string, Tag}>> */
	private array $overrides = [];

	public function __construct(
		protected BlockBuilder $builder,
		protected BlockPaletteEntry $entry,
		protected ?string $stringId = null,
	) {
	}

	public function getBuilder() : BlockBuilder
	{
		return $this->builder;
	}

	public function getStringId() : string
	{
		return $this->stringId ?? $this->builder->getStringId();
	}

	public function getBlock() : Block
	{
		return $this->builder->paletteBlock($this->getStringId());
	}

	/**
	 * Use the final palette entry, including component overrides of flattened IDs.
	 * @param array<string, Tag> $states
	 * @internal Returned tags belong to the palette and must not be modified.
	 */
	public function resolveComponent(string $name, array $states) : ?Tag
	{
		$root = $this->entry->getStates()->getRoot();
		if (!isset($this->overrides[$name])) {
			$candidates = [];
			foreach ($root->getListTag("permutations") ?? [] as $permutation) {
				$value = $permutation->getCompoundTag("components")?->getTag($name);
				if ($value !== null) {
					$candidates[] = [$permutation->getString("condition"), $value];
				}
			}
			// Only the last matching definition of this component is effective.
			$this->overrides[$name] = array_reverse($candidates);
		}
		foreach ($this->overrides[$name] as [$condition, $value]) {
			if (StateCondition::matches($condition, $states)) {
				return $value;
			}
		}
		return $root->getCompoundTag("components")?->getTag($name);
	}

	public function getEntry() : BlockPaletteEntry
	{
		return $this->entry;
	}
}
