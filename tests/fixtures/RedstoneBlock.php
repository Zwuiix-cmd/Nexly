<?php

declare(strict_types=1);

use Nexly\Blocks\BlockBuilder;
use Nexly\Blocks\Components\BlockComponent;
use Nexly\Mappings\BlockMappings;
use pocketmine\block\Block;
use pocketmine\block\BlockBreakInfo;
use pocketmine\block\BlockIdentifier;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\Opaque;

function wireCustom(string $name, BlockComponent ...$components) : Block
{
	$id = "nexlytest:wire_$name";
	$builder = BlockBuilder::create()
		->setStringId($id)
		->setBlock(static fn(int $numericId) => new Opaque(new BlockIdentifier($numericId), 'Wire test', new BlockTypeInfo(BlockBreakInfo::instant())));
	foreach ($components as $component) {
		$builder->addComponent($component);
	}
	$builder->register(creative: false, asItem: false);
	return BlockMappings::getInstance()->getMapping($id)->getBlock();
}
