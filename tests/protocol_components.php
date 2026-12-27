<?php

/*
 * Item components checked against the vanilla component_nbt of bedrock-data.
 * Usage: php tests/protocol_components.php   (exit code 1 on any failure)
 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Nexly\Items\Components\DataDriven\BlockItemComponent;
use Nexly\Items\Components\DataDriven\CameraItemComponent;
use Nexly\Items\Components\DataDriven\DataDrivenItemComponent;
use Nexly\Items\Components\DataDriven\FoilItemComponent;
use Nexly\Items\Components\DataDriven\SeedItemComponent;
use Nexly\Items\Components\DataDriven\StackedByDataItemComponent;
use Nexly\Items\Components\DataDriven\UseDurationItemComponent;
use pocketmine\nbt\LittleEndianNbtSerializer;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\TreeRoot;

$items = json_decode(file_get_contents(pocketmine\BEDROCK_DATA_PATH . 'required_item_list.json'), true, flags: JSON_THROW_ON_ERROR);
$serializer = new LittleEndianNbtSerializer();
$failures = 0;

$cases = [
	"minecraft:baked_potato" => [new UseDurationItemComponent(32)],
	"minecraft:cod" => [new StackedByDataItemComponent()],
	"minecraft:enchanted_golden_apple" => [new FoilItemComponent()],
	"minecraft:camera" => [new BlockItemComponent("minecraft:camera"), new CameraItemComponent()],
	"minecraft:beetroot_seeds" => [new SeedItemComponent("minecraft:beetroot", ["minecraft:farmland"])],
];

/** @var DataDrivenItemComponent[] $components */
foreach($cases as $item => $components){
	$expected = $serializer->read(base64_decode($items[$item]["component_nbt"], true))->mustGetCompoundTag()->getCompoundTag("components");
	foreach($components as $component){
		$name = $component::getName();
		// round trip so that floats are compared at NBT (32-bit) precision
		$bytes = $serializer->write(new TreeRoot(CompoundTag::create()->setTag($name, $component->toNBT())));
		$actual = $serializer->read($bytes)->mustGetCompoundTag()->getTag($name);
		$vanilla = $expected->getTag($name);
		if($vanilla === null || !$vanilla->equals($actual)){
			$failures++;
			echo "FAIL $item $name: expected " . ($vanilla?->toString() ?? "null") . ", got " . $actual->toString() . PHP_EOL;
		}
	}
}

echo $failures === 0 ? "OK" . PHP_EOL : "$failures failure(s)" . PHP_EOL;
exit($failures === 0 ? 0 : 1);
