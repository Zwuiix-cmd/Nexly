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

namespace Nexly\Tasks;

use Closure;
use Nexly\Blocks\BlockPalette;
use Nexly\Blocks\Components\AsyncBlockComponent;
use Nexly\Blocks\Components\BlockComponent;
use Nexly\Blocks\NexlyBlocks;
use Nexly\Blocks\Permutations\Permutation;
use Nexly\Blocks\Traits\BlockTrait;
use pmmp\thread\ThreadSafeArray;
use pocketmine\block\Block;
use pocketmine\data\bedrock\block\convert\BlockStateReader;
use pocketmine\data\bedrock\block\convert\BlockStateWriter;
use pocketmine\network\mcpe\protocol\serializer\NetworkNbtSerializer;
use pocketmine\network\mcpe\protocol\types\CacheableNbt;
use pocketmine\scheduler\AsyncTask;
use function array_map;
use function base64_decode;
use function base64_encode;
use function is_string;
use function json_decode;
use function json_encode;
use const JSON_THROW_ON_ERROR;

class AsyncRegisterBlocksTask extends AsyncTask
{
	protected ThreadSafeArray $numericIds;
	protected ThreadSafeArray $func;
	protected ThreadSafeArray $properties;
	protected ThreadSafeArray $permutations;
	protected ThreadSafeArray $components;
	protected ThreadSafeArray $traits;
	protected ThreadSafeArray $serializer;
	protected ThreadSafeArray $deserializer;
	protected ThreadSafeArray $paletteEntries;
	protected ThreadSafeArray $stateMappings;

	/**
	 * @param array<string, array{
	 *     int, Closure(int): Block, string, string, string, string,
	 *     (Closure(Block): BlockStateWriter)|null, (Closure(BlockStateReader): Block)|null,
	 *     array<string, array{componentOverrides: BlockComponent[], permutationComponentOverrides: BlockComponent[], asItem: bool}>,
	 *     ?string
	 * }> $blocks
	 */
	public function __construct(array $blocks)
	{
		$this->numericIds = new ThreadSafeArray();
		$this->func = new ThreadSafeArray();
		$this->properties = new ThreadSafeArray();
		$this->permutations = new ThreadSafeArray();
		$this->components = new ThreadSafeArray();
		$this->traits = new ThreadSafeArray();
		$this->serializer = new ThreadSafeArray();
		$this->deserializer = new ThreadSafeArray();
		$this->paletteEntries = new ThreadSafeArray();
		$this->stateMappings = new ThreadSafeArray();

		foreach ($blocks as $stringId => [$numericId, $func, $properties, $permutations, $components, $traits, $serializer, $deserializer, $paletteEntries, $stateMappings]) {
			$this->numericIds[$stringId] = $numericId;
			$this->func[$stringId] = $func;
			$this->properties[$stringId] = $properties;
			$this->permutations[$stringId] = $permutations;
			$this->components[$stringId] = $components;
			$this->traits[$stringId] = $traits;
			$this->serializer[$stringId] = $serializer;
			$this->deserializer[$stringId] = $deserializer;
			$this->paletteEntries[$stringId] = json_encode(array_map(static fn (array $variant) => [
				"componentOverrides" => array_map(static fn (BlockComponent $component) => [
					"name" => $component->getName(),
					"nbt" => base64_encode((new CacheableNbt($component->toNBT()))->getEncodedNbt())
				], $variant["componentOverrides"]),
				"permutationComponentOverrides" => array_map(static fn (BlockComponent $component) => [
					"name" => $component->getName(),
					"nbt" => base64_encode((new CacheableNbt($component->toNBT()))->getEncodedNbt())
				], $variant["permutationComponentOverrides"]),
				"asItem" => $variant["asItem"]
			], $paletteEntries), JSON_THROW_ON_ERROR);
			$this->stateMappings[$stringId] = $stateMappings;
		}
	}

	public function onRun() : void
	{
		foreach ($this->func as $stringId => $blockFunc) {
			// Workers restore the compiled state mappings without transferring the PocketMine model.
			$builder = NexlyBlocks::buildComplex($stringId, $blockFunc)
				->setNumericId($this->numericIds[$stringId])
				->mapSerializer($this->serializer[$stringId])
				->mapDeserializer($this->deserializer[$stringId]);
			foreach (json_decode($this->paletteEntries[$stringId], true, flags: JSON_THROW_ON_ERROR) as $variantId => $variant) {
				$decodeComponents = static fn (array $components) => array_map(
					static fn (array $component) => new AsyncBlockComponent($component["name"], $component["nbt"]),
					$components
				);
				$builder->addPaletteEntry(
					$variantId,
					$variant["asItem"],
					$decodeComponents($variant["componentOverrides"]),
					$decodeComponents($variant["permutationComponentOverrides"])
				);
			}

			foreach (json_decode($this->properties[$stringId], true) as $name => $values) {
				$builder->addPaletteState($name, $values);
			}

			foreach (json_decode($this->permutations[$stringId], true) as $permutation) {
				$p = Permutation::create($permutation["condition"]);

				foreach ($permutation["components"] as $component) {
					$p->addComponent(new AsyncBlockComponent($component["name"], $component["nbt"]));
				}

				$builder->addPermutation($p);
			}

			foreach (json_decode($this->components[$stringId], true) as $component) {
				$builder->addComponent(new AsyncBlockComponent($component["name"], $component["nbt"]));
			}

			foreach (json_decode($this->traits[$stringId], true) as $trait) {
				$identifier = $trait["identifier"] ?? null;
				if (!is_string($identifier)) {
					throw new \InvalidArgumentException("Invalid identifier for trait " . $identifier);
				}

				$nbt = $trait["nbt"] ?? null;
				if (!is_string($nbt)) {
					throw new \InvalidArgumentException("Invalid nbt for trait " . $identifier);
				}

				$builder->addTrait(BlockTrait::fromNBT(
					$identifier,
					(new NetworkNbtSerializer())->read(base64_decode($nbt, true))->getTag()
				));
			}

			$stateMappings = $this->stateMappings[$stringId];
			$builder->register(false, false, true, $stateMappings === null ? null : json_decode($stateMappings, true, flags: JSON_THROW_ON_ERROR));
		}

		// Sort the block palette
		BlockPalette::getInstance()->apply();
	}
}
