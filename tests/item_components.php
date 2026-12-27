<?php

/*
 * Data-driven item NBT checks, without a server.
 * Usage: php tests/item_components.php   (exit code 1 on any failure)
 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Nexly\Items\Components\DataDriven\DataDriven;
use Nexly\Items\Components\DataDriven\DataDrivenComponentIds;
use Nexly\Items\Components\DataDriven\DataDrivenItemBuilder;
use Nexly\Items\Components\DataDriven\Property\CreativeCategoryProperty;
use Nexly\Items\Components\DataDriven\Property\CreativeGroupProperty;
use Nexly\Items\Components\DataDriven\Property\IconProperty;
use Nexly\Items\Components\DataDriven\Types\ItemBlockVisual;
use Nexly\Items\NexlyItems;
use pocketmine\block\Block;
use pocketmine\block\VanillaBlocks;
use pocketmine\item\Item;
use pocketmine\item\ItemIdentifier;
use pocketmine\item\ItemTypeIds;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\StringTag;

$failures = 0;
function check(string $label, mixed $expected, mixed $actual) : void{
	global $failures;
	if($expected !== $actual){
		$failures++;
		echo "FAIL $label: expected " . var_export($expected, true) . ", got " . var_export($actual, true) . PHP_EOL;
	}
}

function components(DataDrivenItemBuilder $builder) : CompoundTag{
	return $builder->toNBT()->getCompoundTag("components");
}

/** @return array<string, string>|null texture name => value */
function textures(DataDrivenItemBuilder $builder) : ?array{
	$icon = components($builder)->getCompoundTag("item_properties")->getCompoundTag("minecraft:icon");
	if($icon === null){
		return null;
	}
	$result = [];
	foreach($icon->getCompoundTag("textures")->getValue() as $name => $tag){
		$result[$name] = $tag->getValue();
	}
	return $result;
}

function blockAsIcon(DataDrivenItemBuilder $builder) : ?int{
	return components($builder)->getCompoundTag(DataDrivenComponentIds::BLOCK_PLACER->getValue())?->getByte("canUseBlockAsIcon");
}

function id() : ItemIdentifier{
	return new ItemIdentifier(ItemTypeIds::newId());
}

$simple = NexlyItems::registerDataDriven("test:simple", new #[DataDriven] class(id(), "Simple") extends Item{});
check("simple icon", ["default" => "simple"], textures($simple));
$properties = components($simple)->getCompoundTag("item_properties");
check("no implicit category", null, $properties->getTag("creative_category"));
check("no implicit group", null, $properties->getTag("creative_group"));

$custom = NexlyItems::registerDataDriven("test:custom", new
	#[DataDriven]
	#[IconProperty("base", dyed: "base_dyed", trim: "base_trim")]
	#[CreativeCategoryProperty(3)]
	#[CreativeGroupProperty("itemGroup.name.sword")]
	class(id(), "Custom") extends Item{});
check("custom icon", ["default" => "base", "dyed" => "base_dyed", "icon_trim" => "base_trim"], textures($custom));
$properties = components($custom)->getCompoundTag("item_properties");
$category = $properties->getTag("creative_category");
$group = $properties->getTag("creative_group");
check("category type", IntTag::class, $category === null ? null : $category::class);
check("category value", 3, $category?->getValue());
check("group type", StringTag::class, $group === null ? null : $group::class);
check("group value", "itemGroup.name.sword", $group?->getValue());

$visual = NexlyItems::registerDataDriven("test:visual", new #[DataDriven] #[ItemBlockVisual] class(id(), "Visual") extends Item{
	public function getBlock(?int $clickedFace = null) : Block{ return VanillaBlocks::STONE(); }
});
check("block visual has no default icon", null, textures($visual));
check("block visual flag", 1, blockAsIcon($visual));
$visual->addProperty(new IconProperty("override"));
check("programmatic icon flag", 0, blockAsIcon($visual));
$visual->removeProperty(IconProperty::getName());
check("removing override restores block visual", 1, blockAsIcon($visual));

$explicit = NexlyItems::registerDataDriven("test:explicit", new #[DataDriven] #[ItemBlockVisual] #[IconProperty("chosen")] class(id(), "Explicit") extends Item{
	public function getBlock(?int $clickedFace = null) : Block{ return VanillaBlocks::STONE(); }
});
check("explicit icon wins", ["default" => "chosen"], textures($explicit));
check("explicit icon flag", 0, blockAsIcon($explicit));

$parser = \pocketmine\item\StringToItemParser::getInstance();
$existing = $parser->parse("diamond");
foreach(["one", "two"] as $namespace){
	$item = new #[DataDriven] class(id(), "Test Diamond") extends Item{};
	$fullId = $namespace . ":diamond";
	NexlyItems::register($fullId, $item, \Nexly\Items\Creative\CreativeInfo::hidden());
	check("namespaced parser $namespace", $item->getTypeId(), $parser->parse($fullId)?->getTypeId());
	check("legacy ID $namespace", $fullId, \pocketmine\data\bedrock\item\upgrade\LegacyItemIdToStringIdMap::getInstance()->legacyToString($item->getTypeId()));
}
check("vanilla parser alias preserved", $existing->getTypeId(), $parser->parse("diamond")?->getTypeId());

echo $failures === 0 ? "OK" . PHP_EOL : "$failures failure(s)" . PHP_EOL;
exit($failures === 0 ? 0 : 1);
