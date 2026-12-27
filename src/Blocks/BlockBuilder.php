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

use Closure;
use Generator;
use Nexly\Blocks\Components\BlockComponent;
use Nexly\Blocks\Components\BlockComponentIds;
use Nexly\Blocks\Components\BlockEntityBlockComponent;
use Nexly\Blocks\Components\BreathabilityBlockComponent;
use Nexly\Blocks\Components\ChestObstructionBlockComponent;
use Nexly\Blocks\Components\CollisionBoxBlockComponent;
use Nexly\Blocks\Components\ConnectionRuleComponent;
use Nexly\Blocks\Components\CraftingTableBlockComponent;
use Nexly\Blocks\Components\DestructibleByExplosionBlockComponent;
use Nexly\Blocks\Components\DestructibleByMiningBlockComponent;
use Nexly\Blocks\Components\DisplayNameBlockComponent;
use Nexly\Blocks\Components\EntityFallOnBlockComponent;
use Nexly\Blocks\Components\FlammableBlockComponent;
use Nexly\Blocks\Components\FrictionBlockComponent;
use Nexly\Blocks\Components\GeometryBlockComponent;
use Nexly\Blocks\Components\InstrumentSoundBlockComponent;
use Nexly\Blocks\Components\ItemVisualBlockComponent;
use Nexly\Blocks\Components\LightDampeningBlockComponent;
use Nexly\Blocks\Components\LightEmissionBlockComponent;
use Nexly\Blocks\Components\MapColorBlockComponent;
use Nexly\Blocks\Components\MaterialInstancesBlockComponent;
use Nexly\Blocks\Components\MovableBlockComponent;
use Nexly\Blocks\Components\OnInteractBlockComponent;
use Nexly\Blocks\Components\OnPlayerPlacingBlockComponent;
use Nexly\Blocks\Components\PrecipitationInteractionsBlockComponent;
use Nexly\Blocks\Components\ReplaceableBlockComponent;
use Nexly\Blocks\Components\SelectionBoxBlockComponent;
use Nexly\Blocks\Components\SupportBlockComponent;
use Nexly\Blocks\Components\TickBlockComponent;
use Nexly\Blocks\Components\Types\BoxCollision;
use Nexly\Blocks\Components\Types\BreathabilityType;
use Nexly\Blocks\Components\Types\ConnectionType;
use Nexly\Blocks\Components\Types\Material;
use Nexly\Blocks\Components\Types\MaterialType;
use Nexly\Blocks\Components\Types\MovementType;
use Nexly\Blocks\Components\Types\NoteInstrument;
use Nexly\Blocks\Components\Types\ObstructionRule;
use Nexly\Blocks\Components\Types\PrecipitationType;
use Nexly\Blocks\Components\Types\RenderMethod;
use Nexly\Blocks\Components\Types\StickyType;
use Nexly\Blocks\Components\Types\SupportShape;
use Nexly\Blocks\Components\Types\TintMethod;
use Nexly\Blocks\Components\Types\UseDefaultVisual;
use Nexly\Blocks\Mappers\BlockMapper;
use Nexly\Blocks\Permutations\CartesianProduct;
use Nexly\Blocks\Permutations\Permutation;
use Nexly\Blocks\Redstone\RedstoneModels;
use Nexly\Blocks\Traits\BlockTrait;
use Nexly\Blocks\Traits\OpeningPowerProperty;
use Nexly\Blocks\Traits\PlacementProperty;
use Nexly\Blocks\Traits\TraitId;
use Nexly\Blocks\Traits\TraitProperty;
use Nexly\Blocks\Traits\TraitStateId;
use Nexly\Blocks\Traits\TwoBlockPartProperty;
use Nexly\Blocks\Vanilla\HeadBlock;
use Nexly\Blocks\Vanilla\ManualOpening;
use Nexly\Blocks\Vanilla\NativeBlockAdapter;
use Nexly\Blocks\Vanilla\TraitBlock;
use Nexly\Blocks\Vanilla\WaterCompatibility;
use Nexly\Events\Impl\BlockLoaderEvent;
use Nexly\Helpers\ComponentHelper;
use Nexly\Helpers\NbtTagValidator;
use Nexly\Items\Components\DataDriven\DataDrivenItemBuilder;
use Nexly\Items\Components\DataDriven\DataDrivenItemComponent;
use Nexly\Items\Components\DataDriven\Property\PropertyItemComponent;
use Nexly\Items\Components\Legacy\LegacyItemBuilder;
use Nexly\Items\Components\Legacy\LegacyItemComponent;
use Nexly\Items\Creative\CreativeInfo;
use Nexly\Items\Creative\NexlyCreative;
use Nexly\Items\ItemBuilder;
use Nexly\Items\ItemVersion;
use Nexly\Mappings\BlockMappings;
use Nexly\Mappings\ItemMappings;
use Nexly\Recipes\NexlyRecipes;
use Nexly\Recipes\Types\Recipe;
use pocketmine\block\ActivatorRail;
use pocketmine\block\Anvil;
use pocketmine\block\Azalea;
use pocketmine\block\Bell;
use pocketmine\block\block;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\BlockTypeTags;
use pocketmine\block\BrewingStand;
use pocketmine\block\Button;
use pocketmine\block\Cactus;
use pocketmine\block\CactusFlower;
use pocketmine\block\Campfire;
use pocketmine\block\Candle;
use pocketmine\block\CraftingTable;
use pocketmine\block\DetectorRail;
use pocketmine\block\Door;
use pocketmine\block\DoublePlant;
use pocketmine\block\EndRod;
use pocketmine\block\Farmland;
use pocketmine\block\Fence;
use pocketmine\block\FenceGate;
use pocketmine\block\FloorSign;
use pocketmine\block\Flowable;
use pocketmine\block\Flower;
use pocketmine\block\FlowerPot;
use pocketmine\block\Furnace;
use pocketmine\block\Glass;
use pocketmine\block\GlassPane;
use pocketmine\block\Grass;
use pocketmine\block\GrassPath;
use pocketmine\block\Hopper;
use pocketmine\block\Ladder;
use pocketmine\block\Lantern;
use pocketmine\block\Leaves;
use pocketmine\block\Lever;
use pocketmine\block\NetherFungus;
use pocketmine\block\Opaque;
use pocketmine\block\PoweredRail;
use pocketmine\block\PressurePlate;
use pocketmine\block\Rail;
use pocketmine\block\RedstoneComparator;
use pocketmine\block\RedstoneRepeater;
use pocketmine\block\RedstoneTorch;
use pocketmine\block\RedstoneWire;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\block\Sapling;
use pocketmine\block\Slab;
use pocketmine\block\Slime;
use pocketmine\block\Stair;
use pocketmine\block\Torch;
use pocketmine\block\Transparent;
use pocketmine\block\Trapdoor;
use pocketmine\block\utils\Ageable;
use pocketmine\block\utils\Colored;
use pocketmine\block\Wall;
use pocketmine\block\WallSign;
use pocketmine\block\WitherRose;
use pocketmine\block\Wood;
use pocketmine\data\bedrock\block\BlockStateData;
use pocketmine\data\bedrock\block\BlockStateDeserializeException;
use pocketmine\data\bedrock\block\BlockStateNames;
use pocketmine\data\bedrock\block\BlockStateSerializeException;
use pocketmine\data\bedrock\block\convert\BlockStateReader;
use pocketmine\data\bedrock\block\convert\BlockStateWriter;
use pocketmine\data\bedrock\block\convert\FlattenedIdModel;
use pocketmine\data\bedrock\block\convert\Model;
use pocketmine\data\bedrock\block\convert\property\Property as StateProperty;
use pocketmine\data\bedrock\item\BlockItemIdMap;
use pocketmine\data\bedrock\item\ItemSerializer;
use pocketmine\data\bedrock\item\SavedItemData;
use pocketmine\data\bedrock\item\upgrade\LegacyItemIdToStringIdMap;
use pocketmine\item\ItemBlock;
use pocketmine\item\StringToItemParser;
use pocketmine\item\VanillaItems;
use pocketmine\math\AxisAlignedBB;
use pocketmine\math\Vector3;
use pocketmine\nbt\NBT;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\FloatTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\network\mcpe\convert\BlockStateDictionaryEntry;
use pocketmine\network\mcpe\protocol\types\BlockPaletteEntry;
use pocketmine\network\mcpe\protocol\types\CacheableNbt;
use pocketmine\network\mcpe\protocol\types\ItemTypeEntry;
use pocketmine\utils\AssumptionFailedError;
use pocketmine\world\format\io\GlobalBlockStateHandlers as BlockStateHandlers;
use pocketmine\world\format\io\GlobalItemDataHandlers as ItemDataHandlers;
use ReflectionClass;
use ReflectionProperty;
use function array_keys;
use function array_map;
use function array_push;
use function array_splice;
use function array_values;
use function base64_encode;
use function count;
use function explode;
use function gettype;
use function in_array;
use function is_a;
use function is_bool;
use function is_float;
use function is_int;
use function is_null;
use function is_string;
use function json_encode;
use function ksort;
use function max;
use function min;
use function sort;
use function str_contains;
use function str_starts_with;
use function strtolower;
use const JSON_THROW_ON_ERROR;

class BlockBuilder
{
	protected string $stringId;
	protected ?int $numericId = null;
	protected Closure $block;
	protected ?Closure $serializer = null;
	protected ?Closure $deserializer = null;
	protected ?block $stateBlock = null;
	/** @var array<string, array{componentOverrides: BlockComponent[], permutationComponentOverrides: BlockComponent[], asItem: bool}> */
	protected array $additionalPaletteEntries = [];
	protected ?FlattenedIdModel $flattenedIdModel = null;
	protected ?CreativeInfo $creativeInfo = null;
	protected string $material = MaterialType::Dirt;
	/** @var array<string, block> One representative per flattened identifier. */
	private array $variants = [];

	/** @var array<string> */
	protected array $tags = [];

	/** @var array<BlockComponent> */
	protected array $components = [];
	/** @var array<Permutation> */
	protected array $permutations = [];
	protected ?string $mapper = null;
	/** @var array<BlockTrait> */
	protected array $traits = [];
	/** @var array<StateProperty> */
	protected array $properties = [];
	/** @var array<string, list<bool|int|string>> Extra Bedrock values for PM codec aliases and async restoration. */
	protected array $paletteStateValues = [];

	public static function create() : BlockBuilder
	{
		return new self();
	}

	/**
	 * Get the string identifier for the block.
	 */
	public function getStringId() : string
	{
		return $this->stringId;
	}

	/**
	 * Set the string identifier for the block.
	 *
	 * @return $this
	 */
	public function setStringId(string $stringId) : self
	{
		if (str_starts_with($stringId, "minecraft:")) {
			throw new \InvalidArgumentException("Custom block string ID cannot contain the 'minecraft:' namespace.");
		}

		$this->stringId = $stringId;
		return $this;
	}

	/**
	 * Get the numeric ID for the block, if set.
	 */
	public function getNumericId() : int
	{
		return $this->numericId ??= BlockTypeIds::newId();
	}

	/**
	 * Set the numeric ID for the block.
	 *
	 * @return $this
	 */
	public function setNumericId(?int $numericId) : self
	{
		$this->numericId = $numericId;
		return $this;
	}

	public function getTags() : array
	{
		return $this->tags;
	}

	public function setTags(array $tags) : self
	{
		$this->tags = $tags;
		return $this;
	}

	public function addTag(string $tag) : void
	{
		if (!in_array($tag, $this->tags, true)) {
			$this->tags[] = $tag;
		}
	}

	public function getBlock() : Closure
	{
		return $this->block;
	}

	/**
	 * Set the item instance or a closure that returns an item instance.
	 *
	 * @return $this
	 */
	public function setBlock(Closure $block) : self
	{
		$this->block = $block;
		return $this;
	}

	/**
	 * Set a custom serializer for the block.
	 *
	 * @return $this
	 */
	public function mapSerializer(?Closure $serializer) : self
	{
		if ($serializer === null) {
			$this->serializer = null;
			return $this;
		}

		$ref = new \ReflectionFunction($serializer);

		if (!$ref->isAnonymous()) {
			throw new \InvalidArgumentException("Serializer must be an anonymous Closure.");
		}

		if (!$ref->isStatic()) {
			throw new \InvalidArgumentException("Serializer must be a static Closure.");
		}

		$returnType = $ref->getReturnType();
		if ($returnType !== null && $returnType->getName() !== BlockStateWriter::class) {
			throw new \InvalidArgumentException("Serializer return type must be a " . BlockStateWriter::class . ".");
		}

		$this->serializer = $serializer;
		return $this;
	}

	/**
	 * Set a custom deserializer for the block.
	 *
	 * @return $this
	 */
	public function mapDeserializer(?Closure $deserializer) : self
	{
		if ($deserializer === null) {
			$this->deserializer = null;
			return $this;
		}

		$ref = new \ReflectionFunction($deserializer);

		if (!$ref->isAnonymous()) {
			throw new \InvalidArgumentException("Deserializer must be an anonymous Closure.");
		}

		if (!$ref->isStatic()) {
			throw new \InvalidArgumentException("Deserializer must be a static Closure.");
		}

		if ($ref->getNumberOfParameters() < 1) {
			throw new \InvalidArgumentException("Deserializer must accept a BlockStateReader as its first parameter.");
		}

		$firstParamType = $ref->getParameters()[0]->getType();
		if ($firstParamType !== null && $firstParamType->getName() !== BlockStateReader::class) {
			throw new \InvalidArgumentException("The first parameter of the deserializer must be typed as " . BlockStateReader::class . ".");
		}

		$returnType = $ref->getReturnType();
		if ($returnType !== null) {
			$returnTypeName = $returnType->getName();
			if (!is_a($returnTypeName, block::class, true)) {
				throw new \InvalidArgumentException("Deserializer return type must be an instance of " . block::class . ", got " . $returnTypeName . ".");
			}
		}

		$this->deserializer = $deserializer;
		return $this;
	}

	public function mapFlattenedId(FlattenedIdModel $model) : self
	{
		$this->flattenedIdModel = $model;
		$this->serializer = null;
		$this->deserializer = null;
		return $this;
	}

	/**
	 * Adds another Bedrock palette entry for this block type.
	 *
	 * @param BlockComponent[] $componentOverrides
	 * @param BlockComponent[] $permutationComponentOverrides
	 * @return $this
	 */
	public function addPaletteEntry(string $stringId, bool $asItem = false, array $componentOverrides = [], array $permutationComponentOverrides = []) : self
	{
		if (str_starts_with($stringId, "minecraft:")) {
			throw new \InvalidArgumentException("Custom block string ID cannot contain the 'minecraft:' namespace.");
		}
		if ($stringId === $this->getStringId() || isset($this->additionalPaletteEntries[$stringId])) {
			throw new \InvalidArgumentException("Block palette entry '$stringId' is already registered.");
		}

		$this->additionalPaletteEntries[$stringId] = [
			"componentOverrides" => $componentOverrides,
			"permutationComponentOverrides" => $permutationComponentOverrides,
			"asItem" => $asItem
		];
		return $this;
	}

	/**
	 * Get the CreativeInfo attribute for the block, if set.
	 */
	public function getCreativeInfo() : ?CreativeInfo
	{
		return $this->creativeInfo;
	}

	/**
	 * Set the CreativeInfo attribute for the block.
	 *
	 * @return $this
	 */
	public function setCreativeInfo(?CreativeInfo $creativeInfo) : self
	{
		$this->creativeInfo = $creativeInfo;
		return $this;
	}

	/** Use a terrain atlas sprite for the carried block, keeping PocketMine's native ItemBlock. */
	public function setItemIcon(?string $icon, ?string $variantId = null) : self
	{
		if ($variantId === null || $variantId === $this->getStringId()) {
			return $icon === null
				? $this->removeComponent(BlockComponentIds::ITEM_VISUAL)
				: $this->addComponent(ItemVisualBlockComponent::sprite($icon));
		}
		if (!isset($this->additionalPaletteEntries[$variantId])) {
			throw new \InvalidArgumentException("Unknown block palette entry '$variantId'.");
		}
		$overrides = &$this->additionalPaletteEntries[$variantId]["componentOverrides"];
		if ($icon === null) {
			unset($overrides[BlockComponentIds::ITEM_VISUAL]);
		} else {
			$overrides[BlockComponentIds::ITEM_VISUAL] = ItemVisualBlockComponent::sprite($icon);
		}
		return $this;
	}

	/** @internal */
	public function paletteBlock(string $id) : block
	{
		if ($id === $this->getStringId()) {
			return clone ($this->stateBlock ?? $this->resolveStateBlock());
		}
		if ($this->variants === []) {
			$serializer = BlockStateHandlers::getSerializer();
			foreach ($this->stateBlock->generateStatePermutations() as $state) {
				$key = $serializer->serializeBlock($state)->getName();
				$this->variants[$key] ??= clone $state;
			}
		}
		return clone ($this->variants[$id] ?? throw new \LogicException("No block state for palette entry '$id'."));
	}

	private static function blockItemEntry(string $id, int $numericId) : ItemTypeEntry
	{
		return new ItemTypeEntry($id, $numericId, false, ItemVersion::NONE->getValue(), new CacheableNbt(CompoundTag::create()));
	}

	public function getMaterial() : string
	{
		return $this->material;
	}

	public function setMaterial(string $material) : self
	{
		$this->material = $material;
		return $this;
	}

	/**
	 * Add a BlockComponent to the builder.
	 */
	public function getComponents() : array
	{
		return $this->components;
	}

	/**
	 * Get a BlockComponent by its name.
	 */
	public function getComponent(string $component) : ?BlockComponent
	{
		return $this->components[$component] ?? null;
	}

	/**
	 * Add a BlockComponent to the builder.
	 */
	public function hasComponent(string $component) : bool
	{
		return isset($this->components[$component]);
	}

	/**
	 * Add a BlockComponent to the builder.
	 *
	 * @return $this
	 */
	public function addComponent(BlockComponent $component) : self
	{
		$this->components[$component->getName()] = $component;
		return $this;
	}

	/**
	 * Remove a component by its name.
	 */
	public function removeComponent(string $name) : self
	{
		unset($this->components[$name]);
		return $this;
	}

	public function getPermutations() : array
	{
		return $this->permutations;
	}

	/**
	 * Add a permutation to the builder.
	 *
	 * @return $this
	 */
	public function addPermutation(Permutation $permutation) : self
	{
		$this->permutations[] = $permutation;
		return $this;
	}

	public function setMapper(string $class) : BlockBuilder
	{
		$this->mapper = $class;
		return $this;
	}

	private function needsTraitRuntime() : bool
	{
		if ($this->traits !== [] || $this->hasComponent(BlockComponentIds::PLACEMENT_FILTER) || $this->hasComponent(BlockComponentIds::SUPPORT)) {
			return true;
		}
		foreach ($this->permutations as $permutation) {
			$components = $permutation->getComponents();
			if (isset($components[BlockComponentIds::PLACEMENT_FILTER]) || isset($components[BlockComponentIds::SUPPORT])) {
				return true;
			}
		}
		return false;
	}

	public function getTraits() : array
	{
		return $this->traits;
	}

	/**
	 * Add a trait to the builder.
	 *
	 * @return $this
	 */
	public function addTrait(BlockTrait $trait) : self
	{
		foreach ($this->traits as $existingTrait) {
			if ($existingTrait->getId() === $trait->getId()) {
				throw new \InvalidArgumentException("Block trait '{$trait->getId()}' was added more than once.");
			}
		}
		$this->traits[] = $trait;
		return $this;
	}

	/** @internal */
	protected function validateTraits(block $block) : void
	{
		$this->getStateProperties($block);

		$multiBlock = null;
		foreach ($this->traits as $trait) {
			if ($trait->getId() === TraitId::MULTI_BLOCK) {
				$multiBlock = $trait;
			}
		}
		if ($multiBlock === null) {
			return;
		}

		foreach ($this->traits as $trait) {
			if ($trait === $multiBlock) {
				continue;
			}
			if (
				$trait->getId() !== TraitId::PLACEMENT_DIRECTION ||
				$trait->getState()->getEnabledTraits() !== [TraitStateId::CARDINAL_DIRECTION]
			) {
				throw new \InvalidArgumentException("minecraft:multi_block can only be combined with minecraft:placement_direction enabling only cardinal_direction.");
			}
		}

		if (!$this->hasComponent(BlockComponentIds::MOVABLE)) {
			throw new \InvalidArgumentException("minecraft:multi_block requires a base minecraft:movable component.");
		}
		self::validateMultiBlockComponents($multiBlock, $this->components, false);
		foreach ($this->permutations as $permutation) {
			self::validateMultiBlockComponents($multiBlock, $permutation->getComponents(), true);
		}
	}

	/**
	 * @param BlockComponent[] $componentOverrides
	 * @param BlockComponent[] $permutationComponentOverrides
	 */
	private function validateVariantOverrides(array $componentOverrides, array $permutationComponentOverrides) : void
	{
		foreach ($permutationComponentOverrides as $component) {
			Permutation::validateComponent($component);
		}
		if ($componentOverrides !== [] || $permutationComponentOverrides !== []) {
			foreach ($this->traits as $trait) {
				if ($trait->getId() === TraitId::MULTI_BLOCK) {
					self::validateMultiBlockComponents($trait, $componentOverrides, false);
					self::validateMultiBlockComponents($trait, $permutationComponentOverrides, true);
				}
			}
		}
	}

	/** @param BlockComponent[] $components */
	private static function validateMultiBlockComponents(BlockTrait $trait, array $components, bool $permutation) : void
	{
		$vertical = in_array($trait->getMultiBlockDirection(), ["up", "down"], true);
		foreach ($components as $component) {
			$name = $component->getName();
			if ($permutation && in_array($name, [
				BlockComponentIds::MOVABLE,
				BlockComponentIds::PLACEMENT_FILTER,
				BlockComponentIds::REPLACEABLE,
				BlockComponentIds::RANDOM_OFFSET,
				BlockComponentIds::BLOCK_ENTITY,
			], true)) {
				throw new \InvalidArgumentException("Block component '{$name}' is not allowed in a minecraft:multi_block permutation.");
			}
			if ($name === BlockComponentIds::MOVABLE && !in_array($component->toNBT()->getString("movement_type", ""), [MovementType::POPPED, MovementType::IMMOVABLE], true)) {
				throw new \InvalidArgumentException("minecraft:multi_block requires minecraft:movable movement_type 'popped' or 'immovable'.");
			}
			if ($name === BlockComponentIds::BLOCK_ENTITY) {
				throw new \InvalidArgumentException("minecraft:multi_block cannot be combined with minecraft:block_entity.");
			}
			if ($name === BlockComponentIds::RANDOM_OFFSET && !$vertical) {
				throw new \InvalidArgumentException("minecraft:random_offset can only be used by vertical minecraft:multi_block blocks.");
			}
			if ($name === BlockComponentIds::GEOMETRY && $component->toNBT()->getTag("n_way_visual_rotation") !== null) {
				throw new \InvalidArgumentException("minecraft:multi_block cannot use geometry n_way_visual_rotation.");
			}
			if ($permutation && $name === BlockComponentIds::PRECIPITATION_INTERACTIONS && $vertical) {
				throw new \InvalidArgumentException("Vertical minecraft:multi_block blocks cannot use minecraft:precipitation_interactions in permutations.");
			}
		}
	}

	/**
	 * Generates Bedrock palette values from PocketMine's real block states and adds trait-only states.
	 * Trait values are declared by Nexly because they are not PocketMine runtime properties.
	 *
	 * @return array<string, list<bool|int|string>>
	 */
	protected function getStateProperties(block $block) : array
	{
		$properties = $this->paletteStateValues;
		$descriptors = $this->getStateDescriptors();
		foreach ($descriptors as $name => $descriptor) {
			$properties[$name] ??= [];
		}
		foreach ($block->generateStatePermutations() as $state) {
			$writer = new BlockStateWriter($this->getStringId());
			foreach ($descriptors as $descriptor) {
				$descriptor->serialize($state, $writer);
			}
			foreach ($writer->getBlockStateData()->getStates() as $name => $tag) {
				$value = self::getStateTagValue($tag);
				if (!in_array($value, $properties[$name] ?? [], true)) {
					$properties[$name][] = $value;
				}
			}
		}
		foreach ($this->traits as $trait) {
			foreach ($trait->getProvidedStateValues() as $name => $values) {
				$existingValues = $properties[$name] ?? null;
				$existingSet = $existingValues;
				$traitSet = $values;
				if ($existingSet !== null) {
					sort($existingSet);
				}
				sort($traitSet);
				if ($existingSet !== null && $existingSet !== $traitSet) {
					throw new \InvalidArgumentException("Block property '{$name}' does not match the values required by its trait.");
				}
				$properties[$name] = $values;
			}
		}
		foreach ($properties as $name => $values) {
			if ($values === []) {
				throw new \LogicException("Block state '$name' has no values from PocketMine or its trait definition.");
			}
		}
		return $properties;
	}

	/** @return array<string, StateProperty> */
	private function getStateDescriptors() : array
	{
		$descriptors = [];
		foreach ($this->properties as $property) {
			$descriptors[$property->getName()] = $property;
		}
		if ($this->flattenedIdModel !== null) {
			foreach ($this->flattenedIdModel->getProperties() as $property) {
				$descriptors[$property->getName()] ??= $property;
			}
		}
		return $descriptors;
	}

	private function traitStatesAreMappedByDescriptors() : bool
	{
		$descriptors = $this->getStateDescriptors();
		foreach ($this->traits as $trait) {
			foreach ($trait->getProvidedStateValues() as $name => $_) {
				if (!isset($descriptors[$name])) {
					return false;
				}
			}
		}
		return true;
	}

	private function resolveStateBlock(bool $adapt = true) : block
	{
		$reflection = new \ReflectionFunction($this->getBlock());
		$block = $reflection->invoke($this->getNumericId());
		if (!$block instanceof block) {
			throw new \RuntimeException("The block closure must return an instance of " . block::class);
		}
		return $this->stateBlock = $adapt ? NativeBlockAdapter::adapt($block) : $block;
	}

	public function getProperties() : array
	{
		return $this->properties;
	}

	/**
	 * Add a property to the builder.
	 *
	 * @return $this
	 */
	public function addProperty(StateProperty $property) : self
	{
		foreach ($this->properties as $existing) {
			if ($existing->getName() === $property->getName()) {
				throw new \InvalidArgumentException("PocketMine block property '{$property->getName()}' was added more than once.");
			}
		}
		$this->properties[] = $property;
		return $this;
	}

	/** @internal @param list<bool|int|string> $values */
	public function addPaletteState(string $name, array $values) : self
	{
		$this->paletteStateValues[$name] = $values;
		return $this;
	}

	/**
	 * @internal
	 */
	public function getName() : string
	{
		$itemName = $this->getStringId();
		if (str_contains($itemName, ":")) {
			[, $itemName] = explode(":", $itemName, 2);
		}

		return $itemName;
	}

	protected function getItemFrom(block $block) : ItemBuilder
	{
		$item = $block->asItem();
		if ($item->isNull()) {
			throw new \RuntimeException("The block must have a valid item form to be registered.");
		}

		$itemVersion = ItemVersion::fromItem($item);
		$builder = match ($itemVersion) {
			ItemVersion::LEGACY => LegacyItemBuilder::create(),
			ItemVersion::DATA_DRIVEN => DataDrivenItemBuilder::create(),
			default => throw new AssumptionFailedError("Unsupported item itemVersion."),
		};
		$builder->setStringId($this->getStringId());
		$builder->setNumericId($item->getTypeId());
		$builder->setItem($item);

		if ($builder instanceof LegacyItemBuilder) {
			$builder->loadFromItems();
		} elseif ($builder instanceof DataDrivenItemBuilder) {
			$builder->loadProperties();
			$builder->loadComponents();
		}

		$reflection = new ReflectionClass($item);
		$attributes = $reflection->getAttributes();

		foreach ($attributes as $attribute) {
			$instance = $attribute->newInstance();

			if ($builder instanceof DataDrivenItemBuilder) {
				if ($instance instanceof PropertyItemComponent) {
					$builder->addProperty($instance);
				} elseif ($instance instanceof DataDrivenItemComponent) {
					$builder->addComponent($instance);
				}
			}

			if ($builder instanceof LegacyItemBuilder) {
				if ($instance instanceof LegacyItemComponent) {
					$builder->addComponent($instance);
				}
			}
		}

		return $builder;
	}

	/**
	 * Build a palette entry with its final component and permutation overrides.
	 */
	public function toNBT(array $componentOverrides = [], array $permutationComponentOverrides = []) : CompoundTag
	{
		$block = $this->stateBlock ?? $this->resolveStateBlock();
		$this->validateTraits($block);
		$this->validateVariantOverrides($componentOverrides, $permutationComponentOverrides);
		$stateProperties = $this->getStateProperties($block);
		$permutations = [];
		foreach ($this->permutations as $permutation) {
			$permutation = clone $permutation;
			foreach ($permutationComponentOverrides as $component) {
				$permutation->addComponent($component);
			}
			$permutations[] = $permutation->toNBT();
		}

		$components = CompoundTag::create();
		foreach ($this->components as $k => $component) {
			$components->setTag($component->getName(), $component->toNBT());
		}
		foreach ($componentOverrides as $component) {
			$components->setTag($component->getName(), $component->toNBT());
		}

		$properties = [];
		foreach ($stateProperties as $name => $values) {
			foreach ($this->traits as $trait) {
				if (in_array($name, $trait->getState()->getNames(), true)) {
					continue 2;
				}
			}

			$enum = array_map(static fn (bool|int|string $value) => match (true) {
				is_bool($value) => new ByteTag((int) $value),
				is_int($value) => new IntTag($value),
				is_string($value) => new StringTag($value),
			}, $values);
			$properties[] = CompoundTag::create()
				->setString("name", $name)
				->setTag("enum", new ListTag($enum));
		}

		$traits = new ListTag(array_map(fn (BlockTrait $trait) => $trait->toNBT(), $this->traits), NBT::TAG_Compound);

		$nbt = CompoundTag::create()
			->setTag("components", $components)
			->setTag("traits", $traits)
			->setTag("permutations", new ListTag($permutations, NBT::TAG_Compound))
			->setTag("properties", new ListTag($properties, NBT::TAG_Compound))
			->setTag(
				"menu_category",
				CompoundTag::create()
				->setTag("category", new StringTag(strtolower($this->getCreativeInfo()?->getCategory()?->name ?? "none")))
				->setTag("group", new StringTag(strtolower($this->getCreativeInfo()?->getGroup()?->value ?? "none")))
				->setTag("is_hidden_in_commands", new ByteTag($this->getCreativeInfo()?->isHidden() ?? false))
			)
			->setTag("blockTags", new ListTag(array_map(fn (string $tag) => new StringTag($tag), $this->tags), NBT::TAG_String))
			->setTag(
				"vanilla_block_data",
				CompoundTag::create()
				->setTag("block_id", new IntTag(BlockMappings::getInstance()->nextRuntimeId()))
				->setTag("material", new StringTag($this->material))
			)
			->setTag("molangVersion", new IntTag(13));
		NbtTagValidator::assertFloat32($nbt);
		return $nbt;
	}

	/**
	 * Register the item with the provided string identifier and callbacks.
	 *
	 * @return $this
	 */
	public function register(bool $creative = true, bool $autoload = true, bool $async = false, ?array $asyncStateMappings = null, bool $asItem = true) : self
	{
		if (!isset($this->block)) {
			throw new \RuntimeException("Block instance is not set. Use setBlock() to set it before registering.");
		}

		$stringId = $this->getStringId();
		$numericId = $this->getNumericId();

		$ref = new \ReflectionFunction($this->getBlock());
		if (!$ref->isStatic()) {
			throw new \RuntimeException("Block method is not static.");
		}

		$parameters = $ref->getParameters();
		if (count($parameters) !== 1) {
			throw new \RuntimeException("Block method has only one parameter.");
		}

		$declaredPermutations = count($this->permutations);
		$explicitMovement = $this->getComponent(BlockComponentIds::MOVABLE);
		$block = $this->resolveStateBlock($autoload || $async);
		$this->loadComponents($block, $autoload, $async);
		if ($explicitMovement !== null) {
			$this->addComponent($explicitMovement);
		}
		if ($autoload && !$async) {
			WaterCompatibility::apply($this, $block);
		}
		if ($block::class === Opaque::class && $this->needsTraitRuntime() && $this->getStateDescriptors() === []
			&& $this->serializer === null && $this->deserializer === null) {
			$block = $this->stateBlock = new TraitBlock(
				$block, $this->traits,
				$this->getComponent(BlockComponentIds::CONNECTION_RULE)?->toNBT(),
				$this->getComponent(BlockComponentIds::PLACEMENT_FILTER)?->toNBT()
			);
			foreach ($block->getTraitStates() as $name => $default) {
				$this->addProperty(new TraitProperty($name, $default));
			}
			if (isset($block->getTraitStates()[TwoBlockPartProperty::NAME])) {
				$this->addComponent($explicitMovement ?? new MovableBlockComponent(MovementType::POPPED));
			}
		}
		$stateProperties = $this->getStateProperties($block);
		$descriptors = $this->getStateDescriptors();
		if ($this->mapper !== null) {
			/** @var BlockMapper $mapper */
			$mapper = new ($this->mapper)();
			$visualStates = $stateProperties;
			if ($block instanceof ManualOpening) {
				// The last power input is persistent, but only the open bit changes the model.
				unset($visualStates[OpeningPowerProperty::NAME]);
			}
			$mapper->apply($this, $block, $visualStates);
		}
		if ($autoload && $declaredPermutations > 0 && count($this->permutations) > $declaredPermutations) {
			// Generated defaults come first. The consumer may override one component
			// without replacing the shape or the other defaults for the same state.
			$declared = array_splice($this->permutations, 0, $declaredPermutations);
			array_push($this->permutations, ...$declared);
		}
		if (!($async && $asyncStateMappings !== null) && $this->traits !== [] && ($this->serializer === null || $this->deserializer === null) && !$this->traitStatesAreMappedByDescriptors()) {
			throw new \InvalidArgumentException("Blocks with traits must provide both a serializer and deserializer that preserve their trait-backed states.");
		}
		$blockNbt = $this->toNBT();
		// Check all variants before inserting the first state. Their NBT must be
		// created in registration order because block_id uses the current palette size.
		foreach ($this->additionalPaletteEntries as $variant) {
			$this->validateVariantOverrides($variant["componentOverrides"], $variant["permutationComponentOverrides"]);
		}

		$entries = [];
		foreach ($this->getBlockStateDictionaryEntry($stringId, $stateProperties) as $entry) {
			$entries[] = $entry;
			BlockStateHandlers::getUpgrader()->getBlockIdMetaUpgrader()->addIdMetaToStateMapping($entry->getStateName(), $entry->getMeta(), $entry->generateStateData());
		}

		BlockPalette::getInstance()->insertStates($entries);
		BlockMappings::getInstance()->registerMapping(new BlockMapping($this, new BlockPaletteEntry($stringId, new CacheableNbt($blockNbt))));
		foreach ($this->additionalPaletteEntries as $variantId => $variant) {
			$variantEntries = [];
			foreach ($this->getBlockStateDictionaryEntry($variantId, $stateProperties) as $entry) {
				$variantEntries[] = $entry;
				BlockStateHandlers::getUpgrader()->getBlockIdMetaUpgrader()->addIdMetaToStateMapping($entry->getStateName(), $entry->getMeta(), $entry->generateStateData());
			}
			BlockPalette::getInstance()->insertStates($variantEntries);
			array_push($entries, ...$variantEntries);

			$variantNbt = $this->toNBT($variant["componentOverrides"], $variant["permutationComponentOverrides"]);
			BlockMappings::getInstance()->registerMapping(new BlockMapping($this, new BlockPaletteEntry($variantId, new CacheableNbt($variantNbt)), $variantId));
		}
		RuntimeBlockStateRegistry::getInstance()->register($block);

		$serializer = $this->serializer ?? static fn () => new BlockStateWriter($stringId);
		$deserializer = $this->deserializer ?? static fn (BlockStateReader $in) => clone $block;
		$usesModel = false;
		if ($async && $asyncStateMappings !== null) {
			self::registerAsyncStateMappings($block, $asyncStateMappings);
		} elseif ($this->flattenedIdModel !== null) {
			$model = clone $this->flattenedIdModel;
			if ($descriptors !== []) {
				$modelProperties = [];
				foreach ($model->getProperties() as $descriptor) {
					$modelProperties[$descriptor->getName()] = $descriptor;
				}
				$model->properties(array_values($descriptors + $modelProperties));
			}
			BlockStateHandlers::getRegistrar()->mapFlattenedId($model);
			$usesModel = true;
		} elseif (
			!$async && $this->serializer === null && $this->deserializer === null && ($this->traits === [] || $this->traitStatesAreMappedByDescriptors()) &&
			$descriptors !== [] && count($descriptors) === count($stateProperties)
		) {
			BlockStateHandlers::getRegistrar()->mapModel(Model::create($block, $stringId)->properties(array_values($descriptors)));
			$usesModel = true;
		} else {
			if (!BlockStateHandlers::getSerializer()->isRegistered($block)) {
				BlockStateHandlers::getSerializer()->map($block, $serializer);
			}
			BlockStateHandlers::getDeserializer()->map($stringId, $deserializer);
		}

		if ($async) {
			return $this;
		}

		AsyncInitialization::addAsyncBlock($stringId, [
			$this->numericId,
			$this->block,
			json_encode($stateProperties, JSON_THROW_ON_ERROR),
			json_encode(array_map(fn (Permutation $permutation) => [
				"condition" => $permutation->getCondition(),
				"components" => array_map(fn (BlockComponent $component) => [
					"name" => $component->getName(),
					"nbt" => base64_encode((new CacheableNbt($component->toNBT()))->getEncodedNbt())
				], $permutation->getComponents())
			], $this->permutations), JSON_THROW_ON_ERROR),
			json_encode(array_map(fn (BlockComponent $component) => [
				"name" => $component->getName(),
				"nbt" => base64_encode((new CacheableNbt($component->toNBT()))->getEncodedNbt())
			], $this->getComponents()), JSON_THROW_ON_ERROR),
			json_encode(array_map(fn (BlockTrait $trait) => [
				"identifier" => $trait->getId(),
				"nbt" => base64_encode((new CacheableNbt($trait->toNBT()))->getEncodedNbt()),
			], $this->traits), JSON_THROW_ON_ERROR),
			$usesModel ? null : $this->serializer,
			$usesModel ? null : $this->deserializer,
			$this->additionalPaletteEntries,
			$usesModel ? json_encode(self::compileAsyncStateMappings($block, $entries), JSON_THROW_ON_ERROR) : null,
		]);

		// Multipart internals (for example a piston head) have a block palette entry only.
		if (!$asItem) {
			return $this;
		}
		$item = $block->asItem();
		if ($item instanceof ItemBlock) {
			ItemMappings::registerEntry(self::blockItemEntry($stringId, $block->getTypeId()));
		} else {
			$this->registerItem($block);
		}
		foreach ($this->additionalPaletteEntries as $variantId => $variant) {
			if (!$variant["asItem"]) {
				continue;
			}
			ItemMappings::registerAdditionalEntry(self::blockItemEntry($variantId, ItemMappings::getInstance()->nextNumericId()));
		}
		$this->registerBlockItem($block);

		$creativeInfo = $this->getCreativeInfo() ?? NexlyCreative::detectCreativeInfoFrom($block->asItem());
		$reflection = new ReflectionClass($block->asItem());

		$attributes = $reflection->getAttributes();
		if (count($attributes) > 0) {
			foreach ($attributes as $attribute) {
				$instance = $attribute->newInstance();
				if ($instance instanceof CreativeInfo) {
					$creativeInfo = $instance;
				} elseif ($instance instanceof Recipe) {
					NexlyRecipes::getInstance()->addRecipe(fn () => $attribute->newInstance());
				}
			}
		}

		if ($creative && !$creativeInfo->isHidden()) {
			NexlyCreative::add($block->asItem(), $creativeInfo->getCategory(), $creativeInfo->getGroup());
			foreach ($this->additionalPaletteEntries as $id => $variant) {
				if ($variant["asItem"]) {
					NexlyCreative::add($this->paletteBlock($id)->asItem(), $creativeInfo->getCategory(), $creativeInfo->getGroup());
				}
			}
		}
		return $this;
	}

	public function loadComponents(block $block, bool $autoload, bool $async = false) : void
	{
		if ($autoload) {
			$position = $block->getPosition();
			$modelOffset = $block->getModelPositionOffset();
			// Network boxes point along negative world X. Do not warm the prototype's
			// collision cache, as PocketMine clones it when generating all other states.
			$collisionBoxes = array_map(static fn (AxisAlignedBB $box) => new BoxCollision(
				new Vector3(
					8 - ($box->maxX - $position->getX() - ($modelOffset?->getX() ?? 0.0)) * 16,
					($box->minY - $position->getY() - ($modelOffset?->getY() ?? 0.0)) * 16,
					($box->minZ - $position->getZ() - ($modelOffset?->getZ() ?? 0.0)) * 16 - 8,
				),
				new Vector3(
					($box->maxX - $box->minX) * 16,
					($box->maxY - $box->minY) * 16,
					($box->maxZ - $box->minZ) * 16,
				),
			), (clone $block)->getCollisionBoxes());
			$hasCollision = $collisionBoxes !== [];
			$this->addComponent(new BreathabilityBlockComponent($block->isTransparent() ? BreathabilityType::AIR : BreathabilityType::SOLID));
			$this->addComponent(new CollisionBoxBlockComponent($hasCollision, $collisionBoxes));
			$this->addComponent(new ChestObstructionBlockComponent($hasCollision ? ObstructionRule::SHAPE : ObstructionRule::NEVER));
			$this->addComponent(new DestructibleByExplosionBlockComponent($block->getBreakInfo()->getBlastResistance()));
			$this->addComponent(new DestructibleByMiningBlockComponent($block->getBreakInfo()->getBreakTime(VanillaItems::AIR())));
			$this->addComponent(new DisplayNameBlockComponent($title = "tile." . $this->getStringId() . ".name"));
			$friction = $block->getFrictionFactor();
			$this->addComponent(new FrictionBlockComponent(min(0.9, max(0.0, 1.0 - $friction))));
			$this->addComponent(new LightEmissionBlockComponent($block->getLightLevel()));
			$this->addComponent(new LightDampeningBlockComponent($block->getLightFilter()));
			$this->addComponent(new EntityFallOnBlockComponent(3));
			$this->addComponent(new InstrumentSoundBlockComponent(NoteInstrument::from($block)));
			$this->addComponent(new MovableBlockComponent(MovementType::from($block), StickyType::from($block)));
			$this->addComponent(new PrecipitationInteractionsBlockComponent(match(true) {
				$block instanceof Flowable => PrecipitationType::OBSTRUCT_RAIN_ACCUMULATE_SNOW,
				$block->isSolid(), $block instanceof Transparent => PrecipitationType::OBSTRUCT_RAIN,
				default => PrecipitationType::NONE
			}));
			$this->addComponent(new MaterialInstancesBlockComponent([new Material($this->getName(), renderMethod: match(true) {
				$block->isTransparent() => RenderMethod::ALPHA_TEST_SINGLE_SIDED,
				$block instanceof Opaque => RenderMethod::OPAQUE,
				default => RenderMethod::BLEND,
			})]));

			if ($block->getFlameEncouragement() > 0 || $block->getFlammability() > 0) {
				$this->addComponent(new FlammableBlockComponent($block->getFlameEncouragement(), $block->getFlammability()));
			}
			if ($block->canBeReplaced()) {
				$this->addComponent(new ReplaceableBlockComponent());
			}
			if ($block->ticksRandomly()) {
				$this->addComponent(new TickBlockComponent());
			}

			// Receiving power does not imply conduction. A dynamic emitter's
			// initial strength also cannot describe all its states or tile data.
			if ($block instanceof Flowable && !$this->hasComponent(BlockComponentIds::CONNECTION_RULE)) {
				$this->addComponent(new ConnectionRuleComponent(ConnectionType::NONE));
			}
			if ($block instanceof CraftingTable) {
				$this->addComponent(new CraftingTableBlockComponent(["crafting_table"], 3));
			}
			if ($block instanceof Grass) {
				$this->addComponent(new MapColorBlockComponent("#7CBA46", TintMethod::from($block)));
			} elseif ($block instanceof Colored) {
				$color = $block->getColor()->getRgbValue();
				$this->addComponent(new MapColorBlockComponent([$color->getR(), $color->getG(), $color->getB()], TintMethod::from($block)));
			}

			$containerSlotCount = null;
			if (ComponentHelper::hasTile($block, $containerSlotCount)) {
				$this->addComponent(new BlockEntityBlockComponent(
					true,
					$containerSlotCount,
					containerTitle: $title,
					showUiOnInteraction: !($block instanceof Campfire)
				));
			}
			if (ComponentHelper::hasInteract($block)) {
				$this->addComponent(new OnInteractBlockComponent());
			}
			$shape = SupportShape::from($block);
			if ($shape !== null && !$this->hasComponent(BlockComponentIds::SUPPORT)) {
				$this->addComponent(new SupportBlockComponent($shape));
			}

			$this->addComponent(new SelectionBoxBlockComponent(true));
			$this->addComponent(new OnPlayerPlacingBlockComponent());
		}

		$ev = new BlockLoaderEvent($this, $block);
		$ev->trigger();
		if (!$async) {
			if (!$ev->isAffected() && $autoload) {
				$this->detectDefaultComponent($block); // Detect known block types and apply default components
			}
		}

		$reflection = new ReflectionClass($block);
		$attributes = $reflection->getAttributes();
		if (count($attributes) > 0) {
			foreach ($attributes as $attribute) {
				$instance = $attribute->newInstance();
				if ($instance instanceof BlockComponent) {
					$this->addComponent($instance);
				}
				if ($instance instanceof UseDefaultVisual) {
					$geometry = $this->getComponent(BlockComponentIds::GEOMETRY);
					$material = $this->getComponent(BlockComponentIds::MATERIAL_INSTANCES);
					$this->addComponent(new ItemVisualBlockComponent(is_null($instance->getGeometry()) ? $geometry : new GeometryBlockComponent($instance->getGeometry()), $material));
				}
			}
		}
	}

	/**
	 * Register the block item for the provided block.
	 */
	protected function registerItem(block $block) : void
	{
		$builder = $this->getItemFrom($block);
		$stringId = $this->getStringId();

		ItemDataHandlers::getDeserializer()->map($stringId, fn (SavedItemData $data) => clone $builder->getItem());
		$serializer = ItemDataHandlers::getSerializer();
		$serializers = new ReflectionProperty(ItemSerializer::class, "itemSerializers");
		$serializers->setValue($serializer, $serializers->getValue($serializer) + [
			$builder->getNumericId() => fn () => new SavedItemData($stringId)
		]);

		ItemMappings::getInstance()->registerMapping($builder, new ItemTypeEntry(
			$stringId,
			255 - $builder->getNumericId(),
			$builder->getVersion()->equals(ItemVersion::DATA_DRIVEN),
			$builder->getVersion()->getValue(),
			new CacheableNbt($builder->toNBT())
		));
	}

	/**
	 * Register the block item for the provided block.
	 */
	protected function registerBlockItem(block $block) : void
	{
		$name = $this->getName();
		$stringId = $this->getStringId();

		$parser = StringToItemParser::getInstance();
		$parser->registerBlock($stringId, static fn () => clone $block);
		if ($name !== $stringId && $parser->parse($name) === null) {
			$parser->registerAlias($stringId, $name);
		}
		LegacyItemIdToStringIdMap::getInstance()->add($stringId, 255 - $this->getNumericId());

		$blockItemIdMap = BlockItemIdMap::getInstance();
		$reflection = new ReflectionClass($blockItemIdMap);

		$itemToBlockId = $reflection->getProperty("itemToBlockId");
		/** @var string[] $value */
		$value = $itemToBlockId->getValue($blockItemIdMap);
		$itemMappings = [$stringId => $stringId];
		foreach ($this->additionalPaletteEntries as $variantId => $variant) {
			if ($variant["asItem"]) {
				$itemMappings[$variantId] = $variantId;
				$variantBlock = $this->paletteBlock($variantId);
				$parser->registerBlock($variantId, static fn () => clone $variantBlock);
				$short = explode(":", $variantId, 2)[1] ?? $variantId;
				if ($short !== $variantId && $parser->parse($short) === null) {
					$parser->registerAlias($variantId, $short);
				}
			}
		}
		$itemToBlockId->setValue($blockItemIdMap, $value + $itemMappings);

		$blockToItemId = $reflection->getProperty("blockToItemId");
		/** @var string[] $value */
		$value = $blockToItemId->getValue($blockItemIdMap);
		$blockMappings = [$stringId => $stringId];
		foreach ($this->additionalPaletteEntries as $variantId => $variant) {
			if ($variant["asItem"]) {
				$blockMappings[$variantId] = $variantId;
			}
		}
		$blockToItemId->setValue($blockItemIdMap, $value + $blockMappings);
	}

	protected function getBlockStateDictionaryEntry(?string $stringId = null, ?array $properties = null) : Generator
	{
		$stringId ??= $this->getStringId();
		$properties ??= $this->getStateProperties($this->stateBlock ?? $this->resolveStateBlock());
		if (empty($properties)) {
			return yield new BlockStateDictionaryEntry($stringId, [], 0);
		}

		$stateNames = array_keys($properties);
		$data_ = array_values($properties);
		foreach (CartesianProduct::get($data_) as $meta => $property) {
			$states = [];
			foreach ($property as $i => $data) {
				$states[$stateNames[$i]] = match (true) {
					is_bool($data) => new ByteTag($data),
					is_string($data) => new StringTag($data),
					is_int($data) => new IntTag($data),
					is_float($data) => new FloatTag($data),
					default => throw new \RuntimeException("Invalid block property data type"),
				};
			}

			yield new BlockStateDictionaryEntry($stringId, $states, $meta);
		}
	}

	private static function getStateTagValue(ByteTag|IntTag|StringTag $tag) : bool|int|string
	{
		return $tag instanceof ByteTag ? $tag->getValue() !== 0 : $tag->getValue();
	}

	/**
	 * PocketMine's models contain closures. Workers receive only the states they produce.
	 *
	 * @param BlockStateDictionaryEntry[] $entries
	 * @return array{array<int, array{string, array<string, bool|int|string>}>, array<string, array{array<string, string>, array<string, int>}>}
	 */
	private static function compileAsyncStateMappings(block $block, array $entries) : array
	{
		$serializer = BlockStateHandlers::getSerializer();
		$deserializer = BlockStateHandlers::getDeserializer();
		$serialized = [];
		$deserialized = [];
		foreach ($block->generateStatePermutations() as $state) {
			$data = $serializer->serializeBlock($state);
			$serialized[$state->getStateId()] = [$data->getName(), array_map(self::getStateTagValue(...), $data->getStates())];
		}
		foreach ($entries as $entry) {
			$data = $entry->generateStateData();
			try {
				$stateId = $deserializer->deserialize($data);
			} catch (BlockStateDeserializeException) {
				continue;
			}
			$id = $data->getName();
			$values = array_map(self::getStateTagValue(...), $data->getStates());
			ksort($values);
			if (!isset($deserialized[$id])) {
				$deserialized[$id] = [array_map(gettype(...), $values), []];
			}
			$key = json_encode($values, JSON_THROW_ON_ERROR);
			$deserialized[$id][1][$key] = $stateId;
		}
		return [$serialized, $deserialized];
	}

	private static function registerAsyncStateMappings(block $block, array $mappings) : void
	{
		[$serialized, $deserialized] = $mappings;
		$states = [];
		foreach ($serialized as $stateId => [$id, $values]) {
			$states[$stateId] = BlockStateData::current($id, array_map(
				static fn (bool|int|string $value) => match (true) {
					is_bool($value) => new ByteTag((int) $value),
					is_int($value) => new IntTag($value),
					is_string($value) => new StringTag($value),
				},
				$values
			));
		}
		BlockStateHandlers::getSerializer()->map(
			$block,
			static fn (block $state) : BlockStateData => $states[$state->getStateId()] ??
				throw new BlockStateSerializeException("Unmapped state " . $state->getStateId())
		);
		$registry = RuntimeBlockStateRegistry::getInstance();
		$handler = BlockStateHandlers::getDeserializer();
		foreach ($deserialized as $id => [$types, $stateIds]) {
			$twoParts = $block instanceof Door || $block instanceof DoublePlant;
			$handler->map($id, static function (BlockStateReader $in) use ($id, $types, $stateIds, $registry, $twoParts, $block) : block {
				$values = [];
				foreach ($types as $name => $type) {
					if ($block instanceof ManualOpening && $name === OpeningPowerProperty::NAME) {
						$values[$name] = OpeningPowerProperty::read($in);
						continue;
					}
					if (($block instanceof Stair || $block instanceof Trapdoor || $block instanceof Slab)
						&& in_array($name, [BlockStateNames::MC_CARDINAL_DIRECTION, BlockStateNames::MC_VERTICAL_HALF, PlacementProperty::DOUBLE], true)) {
						$values[$name] = PlacementProperty::read($in, $name, $block instanceof Slab);
						continue;
					}
					$values[$name] = match ($type) {
						"boolean" => $in->readBool($name),
						"integer" => $twoParts && $name === TwoBlockPartProperty::NAME ? TwoBlockPartProperty::readPart($in) : $in->readInt($name),
						"string" => $in->readString($name),
					};
				}
				$key = json_encode($values, JSON_THROW_ON_ERROR);
				$stateId = $stateIds[$key] ?? throw new BlockStateDeserializeException("Unmapped states for '$id': $key");
				return $registry->fromStateId($stateId);
			});
		}
	}

	protected function detectDefaultComponent(block $block) : void
	{
		match (true) {
			// These subclasses also match the broader interfaces/classes below.
			$block instanceof RedstoneRepeater, $block instanceof RedstoneComparator, $block instanceof RedstoneWire => RedstoneModels::apply($this, $block),
			$block instanceof Cactus => BlockCreator::makeCactus($this, $block),
			$block instanceof PoweredRail => BlockCreator::makePoweredRail($this, $block),
			$block instanceof DetectorRail => BlockCreator::makeDetectorRail($this, $block),
			$block instanceof ActivatorRail => BlockCreator::makeActivatorRail($this, $block),
			$block instanceof Ageable => BlockCreator::makeAgeable($this, $block),

			$block instanceof Wood => BlockCreator::makeWood($this, $block),
			$block instanceof Leaves => BlockCreator::makeLeaves($this, $block),
			$block instanceof GrassPath => BlockCreator::makeGrassPath($this, $block),
			$block instanceof Sapling => BlockCreator::makeSapling($this, $block),
			$block instanceof Stair => BlockCreator::makeStair($this, $block),
			$block instanceof Slab => BlockCreator::makeSlab($this, $block),
			$block instanceof Door => BlockCreator::makeDoor($this, $block),
			$block instanceof Fence => BlockCreator::makeFence($this, $block),
			$block instanceof FenceGate => BlockCreator::makeFenceGate($this, $block),
			$block instanceof Wall => BlockCreator::makeWall($this, $block),
			$block instanceof Trapdoor => BlockCreator::makeTrapdoor($this, $block),
			$block instanceof Hopper => BlockCreator::makeHopper($this, $block),
			$block instanceof Furnace => BlockCreator::makeFurnace($this, $block),
			$block instanceof HeadBlock => BlockCreator::makeHead($this, $block),
			$block instanceof Ladder => BlockCreator::makeLadder($this, $block),
			$block instanceof Farmland => BlockCreator::makeFarmland($this, $block),
			$block instanceof Flower => BlockCreator::makeCrossPlant($this, $block),
			$block instanceof RedstoneTorch => BlockCreator::makeTorch($this, $block),
			$block instanceof Torch => BlockCreator::makeTorch($this, $block),
			$block instanceof EndRod => BlockCreator::makeEndRod($this, $block),
			$block instanceof Button => BlockCreator::makeButton($this, $block),
			$block instanceof PressurePlate => BlockCreator::makePressurePlate($this, $block),
			$block instanceof FloorSign => BlockCreator::makeFloorSign($this, $block),
			$block instanceof WallSign => BlockCreator::makeWallSign($this, $block),
			$block instanceof Candle => BlockCreator::makeCandle($this, $block),
			$block instanceof Bell => BlockCreator::makeBell($this, $block),
			$block instanceof Campfire => BlockCreator::makeCampfire($this, $block),
			$block instanceof FlowerPot => BlockCreator::makeFlowerPot($this, $block),
			$block instanceof BrewingStand => BlockCreator::makeBrewingStand($this, $block),
			$block instanceof Anvil => BlockCreator::makeAnvil($this, $block),
			$block instanceof Lantern => BlockCreator::makeLantern($this, $block),
			$block instanceof Rail => BlockCreator::makeRail($this, $block),
			$block instanceof DoublePlant => BlockCreator::makeDoublePlant($this, $block),
			$block instanceof Azalea => BlockCreator::makeAzalea($this, $block),
			$block instanceof WitherRose,
			$block instanceof CactusFlower,
			$block instanceof NetherFungus => BlockCreator::makeCrossPlant($this, $block),
			$block instanceof Glass => BlockCreator::makeGlass($this, $block),
			$block instanceof GlassPane => BlockCreator::makeGlassPane($this, $block),
			$block instanceof Lever => BlockCreator::makeLever($this, $block),
			$block instanceof Slime => BlockCreator::makeSlime($this, $block),
			$block instanceof Colored => BlockCreator::makeSimpleColored($this, $block),
			default => $block->hasTypeTag(BlockTypeTags::POTTABLE_PLANTS)
				? BlockCreator::makeCrossPlant($this, $block)
				: null,
		};
	}
}
