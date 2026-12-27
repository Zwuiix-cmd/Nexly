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

namespace Nexly\Items\Components\DataDriven;

use Nexly\Helpers\NbtTagValidator;
use Nexly\Items\Components\DataDriven\Property\BlockProperty;
use Nexly\Items\Components\DataDriven\Property\CanDestroyInCreative;
use Nexly\Items\Components\DataDriven\Property\DamageProperty;
use Nexly\Items\Components\DataDriven\Property\EnchantableSlotProperty;
use Nexly\Items\Components\DataDriven\Property\EnchantableValueProperty;
use Nexly\Items\Components\DataDriven\Property\HandEquippedProperty;
use Nexly\Items\Components\DataDriven\Property\IconProperty;
use Nexly\Items\Components\DataDriven\Property\LiquidClippedProperty;
use Nexly\Items\Components\DataDriven\Property\MaxStackSizeProperty;
use Nexly\Items\Components\DataDriven\Property\MiningSpeedProperty;
use Nexly\Items\Components\DataDriven\Property\PropertyItemComponent;
use Nexly\Items\Components\DataDriven\Property\ShouldDespawnProperty;
use Nexly\Items\Components\DataDriven\Property\StackedByDataProperty;
use Nexly\Items\Components\DataDriven\Property\UseAnimationProperty;
use Nexly\Items\Components\DataDriven\Property\UseDurationProperty;
use Nexly\Items\Components\DataDriven\Types\ItemBlockVisual;
use Nexly\Items\Components\DataDriven\Types\ItemEnchantSlot;
use Nexly\Items\Components\DataDriven\Types\ItemRepair;
use Nexly\Items\Components\DataDriven\Types\ItemSlot;
use Nexly\Items\ItemBuilder;
use Nexly\Items\ItemVersion;
use pocketmine\block\Air;
use pocketmine\block\VanillaBlocks;
use pocketmine\item\Armor;
use pocketmine\item\Bucket;
use pocketmine\item\Durable;
use pocketmine\item\Dye;
use pocketmine\item\Food;
use pocketmine\item\ProjectileItem;
use pocketmine\item\Record;
use pocketmine\item\SpawnEgg;
use pocketmine\item\Sword;
use pocketmine\item\TieredTool;
use pocketmine\item\Tool;
use pocketmine\item\ToolTier;
use pocketmine\item\VanillaArmorMaterials;
use pocketmine\item\VanillaItems;
use pocketmine\nbt\NBT;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\StringTag;
use function array_map;
use function array_merge;
use function array_unique;
use function array_values;
use function explode;
use function is_string;
use function sprintf;
use function str_contains;

class DataDrivenItemBuilder extends ItemBuilder
{
	/** @var PropertyItemComponent[] */
	protected array $properties = [];
	/** @var DataDrivenItemComponent[] */
	protected array $components = [];
	/** Icon guessed from the identifier, as opposed to one chosen by the caller. */
	private ?IconProperty $defaultIcon = null;

	public static function create() : DataDrivenItemBuilder
	{
		return new self();
	}

	/**
	 * Get the item version for data-driven items.
	 */
	public static function getVersion() : ItemVersion
	{
		return ItemVersion::DATA_DRIVEN;
	}

	/**
	 * @return PropertyItemComponent[]
	 */
	public function getProperties() : array
	{
		return $this->properties;
	}

	/**
	 * Check if a property exists by its name.
	 */
	public function hasProperty(string $name) : bool
	{
		return isset($this->properties[$name]);
	}

	/**
	 * Check if a property exists by its name.
	 *
	 * @return $this
	 */
	public function addProperty(PropertyItemComponent $property) : self
	{
		$this->properties[$property::getName()] = $property;
		if ($property instanceof MaxStackSizeProperty && isset($this->components[DataDrivenComponentIds::MAX_STACK_SIZE->getValue()])) {
			$this->components[DataDrivenComponentIds::MAX_STACK_SIZE->getValue()] = new MaxStackSizeItemComponent($property->getSize());
		} elseif ($property instanceof HandEquippedProperty && isset($this->components[DataDrivenComponentIds::HAND_EQUIPPED->getValue()])) {
			$this->components[DataDrivenComponentIds::HAND_EQUIPPED->getValue()] = new HandEquippedItemComponent($property->getValue());
		}
		return $this;
	}

	/**
	 * Remove a property by its name.
	 *
	 * @return $this
	 */
	public function removeProperty(\BackedEnum|string $name) : self
	{
		$key = is_string($name) ? $name : $name->value;
		unset($this->properties[$key]);
		return $this;
	}

	/**
	 * @return DataDrivenItemComponent[]
	 */
	public function getComponents() : array
	{
		return $this->components;
	}

	/**
	 * Check if a component exists by its name.
	 */
	public function hasComponent(string $name) : bool
	{
		return isset($this->components[$name]);
	}

	/**
	 * Add a DataDrivenComponent to the builder.
	 *
	 * @return $this
	 */
	public function addComponent(DataDrivenItemComponent $component) : self
	{
		$this->components[$component::getName()] = $component;
		if ($component instanceof MaxStackSizeItemComponent && isset($this->properties[MaxStackSizeProperty::getName()])) {
			$this->properties[MaxStackSizeProperty::getName()] = new MaxStackSizeProperty($component->getValue());
		} elseif ($component instanceof HandEquippedItemComponent && isset($this->properties[HandEquippedProperty::getName()])) {
			$this->properties[HandEquippedProperty::getName()] = new HandEquippedProperty($component->getValue());
		}
		return $this;
	}

	/**
	 * Remove a component by its name.
	 */
	public function removeComponent(string $name) : void
	{
		unset($this->components[$name]);
	}

	/**
	 * Create a LegacyItemBuilder from an Item instance.
	 */
	public function toNBT() : CompoundTag
	{
		$nbt = CompoundTag::create();
		$properties = CompoundTag::create();
		foreach ($this->getProperties() as $k => $property) {
			$properties->setTag($property::getName(), $property->toNBT());
		}
		foreach ($this->getComponents() as $k => $component) {
			$tag = $component->toNBT();
			if ($component instanceof BlockPlacerItemComponent && $this->hasProperty(IconProperty::getName())) {
				$tag->setByte("canUseBlockAsIcon", 0);
			}
			$nbt->setTag($component::getName(), $tag);
		}
		$tags = $this->getTags();
		$tagsComponent = $this->components[DataDrivenComponentIds::TAGS->getValue()] ?? null;
		if ($tagsComponent instanceof TagsItemComponent) {
			$tags = array_values(array_unique(array_merge($tags, $tagsComponent->getTags())));
		}
		$nbt->setTag("item_tags", new ListTag(array_map(static fn (string $tag) => new StringTag($tag), $tags), NBT::TAG_String));
		if ($tags !== [] || $tagsComponent instanceof TagsItemComponent) {
			$nbt->setTag(DataDrivenComponentIds::TAGS->getValue(), CompoundTag::create()->setTag("tags", new ListTag(array_map(static fn (string $tag) => new StringTag($tag), $tags), NBT::TAG_String)));
		}

		$nbt->setTag("item_properties", $properties);
		$result = CompoundTag::create()
			->setTag("id", new IntTag($this->getNumericId()))
			->setTag("name", new StringTag($this->getStringId()))
			->setTag("components", $nbt);
		NbtTagValidator::assertFloat32($result);
		return $result;
	}

	/**
	 * Load components from the item instance.
	 *
	 * @return $this
	 */
	public function loadProperties() : self
	{
		$item = $this->getItem();

		$icon = $this->getStringId();
		if (str_contains($icon, ":")) {
			$icon = explode(":", $icon, 2)[1];
		}

		$reflection = new \ReflectionClass($item);

		$this->addProperty($this->defaultIcon = new IconProperty($icon));
		$this->addProperty(new StackedByDataProperty(false));
		$this->addProperty(new ShouldDespawnProperty(false));
		$this->addProperty(new MaxStackSizeProperty($item->getMaxStackSize()));
		$this->addProperty(new HandEquippedProperty($item instanceof Tool));
		$this->addProperty(new CanDestroyInCreative(!$item instanceof Sword));
		$this->addProperty(new LiquidClippedProperty($item instanceof Bucket));
		$this->addProperty(new MiningSpeedProperty($item->getMiningEfficiency(false)));

		if ($item->getAttackPoints() > 1) {
			$this->addProperty(new DamageProperty($item->getAttackPoints() - 1));
		}

		$block = $item->getBlock();
		if (!($block instanceof Air) && empty($reflection->getAttributes(ItemBlockVisual::class))) {
			$this->addProperty(BlockProperty::from($block));
		}

		if ($item instanceof Food) {
			$this->addProperty(new UseDurationProperty(32));
		}

		$this->addProperty(UseAnimationProperty::fromItem($item));
		$this->addProperty(EnchantableSlotProperty::fromItem($item));
		$this->addProperty(EnchantableValueProperty::fromItem($item));
		return $this;
	}

	/**
	 * Load components from the item instance.
	 *
	 * @return $this
	 */
	public function loadComponents() : self
	{
		$item = $this->getItem();

		$this->addComponent(new DisplayNameItemComponent("item." . $this->getStringId() . ".name"));
		$this->addComponent(new EnchantableItemComponent(ItemEnchantSlot::fromItem($item), $item->getEnchantability()));
		$this->addComponent(new MaxStackSizeItemComponent($item->getMaxStackSize()));
		$this->addComponent(new HandEquippedItemComponent($item instanceof Tool));
		$this->addComponent(new FireResistantItemComponent($item->isFireProof()));

		if ($item->getFuelTime() > 0) {
			$this->addComponent(new FuelItemComponent($item->getFuelTime() / 20));
		}

		if ($item instanceof Durable && !$item->isUnbreakable()) {
			$this->addComponent(new DurabilityItemComponent($item->getMaxDurability()));

			$items = [];
			if ($item instanceof Armor) {
				$items[] = ItemRepair::from(RepairableItemComponent::VANILLA_COST_FORMULE, match (true) {
					$item->getMaterial() === VanillaArmorMaterials::LEATHER() => VanillaItems::LEATHER(),
					$item->getMaterial() === VanillaArmorMaterials::IRON() => VanillaItems::IRON_INGOT(),
					$item->getMaterial() === VanillaArmorMaterials::GOLD() => VanillaItems::GOLD_INGOT(),
					$item->getMaterial() === VanillaArmorMaterials::DIAMOND() => VanillaItems::DIAMOND(),
					$item->getMaterial() === VanillaArmorMaterials::NETHERITE() => VanillaItems::NETHERITE_INGOT(),
					$item->getMaterial() === VanillaArmorMaterials::TURTLE() => VanillaItems::SCUTE(),
					default => VanillaItems::AIR(),
				});
			} elseif ($item instanceof TieredTool) {
				$items[] = ItemRepair::from(RepairableItemComponent::VANILLA_COST_FORMULE, ...match (true) {
					$item->getTier() === ToolTier::WOOD => [VanillaBlocks::OAK_WOOD()->asItem(), VanillaBlocks::OAK_LOG()->asItem(), VanillaBlocks::BIRCH_LOG()->asItem(), VanillaBlocks::SPRUCE_LOG()->asItem(), VanillaBlocks::JUNGLE_LOG()->asItem(), VanillaBlocks::ACACIA_LOG()->asItem(), VanillaBlocks::DARK_OAK_LOG()->asItem()],
					$item->getTier() === ToolTier::STONE => [VanillaBlocks::COBBLESTONE()->asItem(), VanillaBlocks::STONE()->asItem()],
					$item->getTier() === ToolTier::COPPER => [VanillaItems::COPPER_INGOT()],
					$item->getTier() === ToolTier::IRON => [VanillaItems::IRON_INGOT()],
					$item->getTier() === ToolTier::GOLD => [VanillaItems::GOLD_INGOT()],
					$item->getTier() === ToolTier::DIAMOND => [VanillaItems::DIAMOND()],
					$item->getTier() === ToolTier::NETHERITE => [VanillaItems::NETHERITE_INGOT()],
					default => [VanillaItems::AIR()],
				});
			}

			$this->addComponent(new RepairableItemComponent($items));
		}

		if ($item instanceof Armor) {
			$this->addComponent(new WearableItemComponent(ItemSlot::fromArmorTypeInfo($item->getArmorSlot()), $item->getDefensePoints()));
			$this->addComponent(ArmorItemComponent::from($item));
		}

		$block = $item->getBlock();
		if (!($block instanceof Air)) {
			// The placed block is the icon of an ItemBlockVisual item, unless an icon was chosen explicitly.
			$reflection = new \ReflectionClass($item);
			$blockAsIcon = $reflection->getAttributes(ItemBlockVisual::class) !== [] && $reflection->getAttributes(IconProperty::class) === [];
			if ($blockAsIcon && ($this->properties[IconProperty::getName()] ?? null) === $this->defaultIcon) {
				$this->removeProperty(IconProperty::getName());
			}

			$this->addComponent(BlockPlacerItemComponent::make(
				block: $block,
				canUseBlockAsIcon: $blockAsIcon && !$this->hasProperty(IconProperty::getName()),
				alignedPlacement: true,
			));
		}

		$cooldown = $item->getCooldownTicks();
		if ($cooldown > 0) {
			$this->addComponent(new CooldownItemComponent($cooldown / 20, $item->getCooldownTag() ?? $this->getStringId()));
		}

		if ($item instanceof Dye) {
			$color = $item->getColor()->getRgbValue();
			$this->addComponent(new DyeableItemComponent(sprintf("%02X%02X%02X%02X", $color->getR(), $color->getG(), $color->getB(), $color->getA())));
		}

		if ($item instanceof SpawnEgg) {
			$this->addComponent(new EntityPlacerItemComponent());
		}

		if ($item instanceof Food) {
			$foodComponent = new FoodItemComponent(
				$item->getFoodRestore(),
				$item->getFoodRestore() > 0 ? $item->getSaturationRestore() / (2 * $item->getFoodRestore()) : 0.0,
				!$item->requiresHunger()
			);
			$residue = $item->getResidue();
			if (!$residue->isNull()) {
				$foodComponent->setUsingConvertsTo($residue);
			}
			$this->addComponent($foodComponent);
			$this->addComponent(new UseModifiersItemComponent(1.6));
		}

		if ($item instanceof ProjectileItem) {
			$this->addComponent(new ProjectileItemComponent());
			$this->addComponent(new ThrowableItemComponent());
		}

		if ($item instanceof Record) {
			$this->addComponent(new RecordItemComponent($item->getRecordType()->getSoundName()));
		}
		return $this;
	}
}
