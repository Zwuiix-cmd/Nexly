<?php

/*
 * Anvil outcomes without a server.
 * Usage: php tests/anvil.php
 */

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Nexly\Anvil\AnvilCalculator;
use pocketmine\block\VanillaBlocks;
use pocketmine\item\enchantment\Enchantment;
use pocketmine\item\enchantment\EnchantmentInstance;
use pocketmine\item\enchantment\Rarity;
use pocketmine\item\enchantment\VanillaEnchantments as Enchantments;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;
use pocketmine\nbt\tag\CompoundTag;

$failures = 0;
function check(string $label, mixed $expected, mixed $actual) : void{
	global $failures;
	if($expected !== $actual){
		$failures++;
		echo "FAIL $label: expected " . var_export($expected, true) . ", got " . var_export($actual, true) . PHP_EOL;
	}
}

function worked(Item $item, int $penalty) : Item{
	$item->getNamedTag()->setInt("RepairCost", $penalty);
	return $item;
}

function enchanted(Item $item, Enchantment $type, int $level) : Item{
	return $item->addEnchantment(new EnchantmentInstance($type, $level));
}

$air = VanillaItems::AIR();
$sword = VanillaItems::DIAMOND_SWORD();
check("empty input", null, AnvilCalculator::calculate($air, $air, "Blade"));
check("unchanged name", null, AnvilCalculator::calculate($sword, $air, $sword->getName()));
check("empty name on unnamed item", null, AnvilCalculator::calculate($sword, $air, ""));
check("invalid UTF-8 name", null, AnvilCalculator::calculate($sword, $air, "\xFF"));

$named = worked($sword->setCustomName("Old")->setLore(["Lore"]), 3);
$named->getNamedTag()->getCompoundTag("display")->setString("FilteredName", "Old filtered");
$renamed = AnvilCalculator::calculate($named, $air, "Blade");
check("rename output", "Blade", $renamed?->output->getCustomName());
check("rename levels", 4, $renamed?->levels);
check("rename material count", 0, $renamed?->materialCount);
check("rename penalty", 3, $renamed?->output->getNamedTag()->getInt("RepairCost"));
check("rename keeps lore", ["Lore"], $renamed?->output->getLore());
check("rename clears obsolete filtered name", null, $renamed?->output->getNamedTag()->getCompoundTag("display")?->getTag("FilteredName"));
check("rename leaves input name", "Old", $named->getCustomName());
check("rename leaves input filtered name", "Old filtered", $named->getNamedTag()->getCompoundTag("display")->getString("FilteredName"));
check("clear name", "", AnvilCalculator::calculate($named, $air, "")?->output->getCustomName());
check("null name leaves input unchanged", null, AnvilCalculator::calculate($named, $air));
$stack = VanillaItems::STICK()->setCount(16);
check("rename preserves stack count", 16, AnvilCalculator::calculate($stack, $air, "Named stack")?->output->getCount());

$diamonds = VanillaItems::DIAMOND()->setCount(10);
$damaged = VanillaItems::DIAMOND_SWORD()->setDamage(1000);
$repair = AnvilCalculator::calculate($damaged, $diamonds);
check("material repair damage", 0, $repair?->output->getDamage());
check("material repair levels", 3, $repair?->levels);
check("material repair count", 3, $repair?->materialCount);
check("material repair penalty", 1, $repair?->output->getNamedTag()->getInt("RepairCost"));
check("material repair leaves input unchanged", 1000, $damaged->getDamage());
check("material repair leaves material unchanged", 10, $diamonds->getCount());
check("material repair with one diamond", 610, AnvilCalculator::calculate($damaged, VanillaItems::DIAMOND())?->output->getDamage());
check("wrong material", null, AnvilCalculator::calculate($damaged, VanillaItems::IRON_INGOT(), "Blade"));
check("useless material blocks rename", null, AnvilCalculator::calculate(VanillaItems::DIAMOND_SWORD(), $diamonds, "Blade"));
check("planks repair wooden tools", 25, AnvilCalculator::calculate(VanillaItems::WOODEN_PICKAXE()->setDamage(39), VanillaBlocks::OAK_PLANKS()->asItem())?->output->getDamage());
check("stone tag repairs stone tools", 18, AnvilCalculator::calculate(VanillaItems::STONE_PICKAXE()->setDamage(50), VanillaBlocks::COBBLED_DEEPSLATE()->asItem())?->output->getDamage());
check("iron ingots repair chainmail", true, AnvilCalculator::calculate(VanillaItems::CHAINMAIL_BOOTS()->setDamage(10), VanillaItems::IRON_INGOT()) !== null);
check("scutes repair turtle helmets", true, AnvilCalculator::calculate(VanillaItems::TURTLE_HELMET()->setDamage(10), VanillaItems::SCUTE()) !== null);

$second = worked(VanillaItems::DIAMOND_SWORD()->setDamage(1000), 3);
$combined = AnvilCalculator::calculate(worked($damaged, 1), $second);
check("same tool repair damage", 252, $combined?->output->getDamage());
check("same tool levels include both penalties", 6, $combined?->levels);
check("same tool repair count", 1, $combined?->materialCount);
check("same tool repair penalty", 7, $combined?->output->getNamedTag()->getInt("RepairCost"));
check("same tool leaves material damage", 1000, $second->getDamage());
check("another tool cannot repair", null, AnvilCalculator::calculate($damaged, VanillaItems::DIAMOND_PICKAXE()));

$sharpness = Enchantments::SHARPNESS();
$unbreaking = Enchantments::UNBREAKING();
$sharpSword = enchanted(VanillaItems::DIAMOND_SWORD(), $sharpness, 4);
$sharpBook = enchanted(VanillaItems::ENCHANTED_BOOK(), $sharpness, 4);
$merge = AnvilCalculator::calculate($sharpSword, $sharpBook);
check("equal enchantments upgrade", 5, $merge?->output->getEnchantmentLevel($sharpness));
check("enchantment work only charges added levels", 1, $merge?->levels);
check("enchantment costs one book", 1, $merge?->materialCount);
check("enchantment above cap is unchanged", null, AnvilCalculator::calculate($merge->output, $sharpBook));
check("enchantment merge leaves input enchantment", 4, $sharpSword->getEnchantmentLevel($sharpness));
check("enchantment merge leaves book enchantment", 4, $sharpBook->getEnchantmentLevel($sharpness));
$unserializableBook = enchanted(clone $sharpBook, new Enchantment("Unmapped", Rarity::COMMON, 0, 0, 1), 1);
check("book with unmapped enchantment is rejected", null, AnvilCalculator::calculate($sharpSword, $unserializableBook));

$thorns = Enchantments::THORNS();
$thornsBook = enchanted(VanillaItems::ENCHANTED_BOOK(), $thorns, 2);
check("rare book multiplier", 8, AnvilCalculator::calculate(VanillaItems::DIAMOND_CHESTPLATE(), $thornsBook)?->levels);
check("secondary enchantment target", 2, AnvilCalculator::calculate(VanillaItems::DIAMOND_BOOTS(), $thornsBook)?->output->getEnchantmentLevel($thorns));
check("inapplicable book blocks rename in creative", null, AnvilCalculator::calculate($sharpSword, $thornsBook, "Blade", true));

$unbreakingBook = enchanted(VanillaItems::ENCHANTED_BOOK(), $unbreaking, 1);
$trident = AnvilCalculator::calculate(VanillaItems::TRIDENT(), $unbreakingBook);
check("trident receives unbreaking", 1, $trident?->output->getEnchantmentLevel($unbreaking));
check("trident refuses sharpness", null, AnvilCalculator::calculate(VanillaItems::TRIDENT(), $sharpBook));

$unbreakingCopy = enchanted(VanillaItems::DIAMOND_SWORD()->setDamage(1000), $unbreaking, 1);
$repairAndEnchant = AnvilCalculator::calculate(VanillaItems::DIAMOND_SWORD()->setDamage(1000), $unbreakingCopy, "Blade");
check("combined repair and enchantment damage", 252, $repairAndEnchant?->output->getDamage());
check("combined repair and enchantment level", 1, $repairAndEnchant?->output->getEnchantmentLevel($unbreaking));
check("combined rename, repair and same-tool enchantment cost", 5, $repairAndEnchant?->levels);

$mergedBooks = AnvilCalculator::calculate($sharpBook, $unbreakingBook);
check("book to book retains original enchantment", 4, $mergedBooks?->output->getEnchantmentLevel($sharpness));
check("book to book adds new enchantment", 1, $mergedBooks?->output->getEnchantmentLevel($unbreaking));
$namedBook = VanillaItems::BOOK()->setCustomName("Notes");
$converted = AnvilCalculator::calculate($namedBook, $unbreakingBook);
check("plain book becomes enchanted book", VanillaItems::ENCHANTED_BOOK()->getTypeId(), $converted?->output->getTypeId());
check("book conversion retains original name", "Notes", $converted?->output->getCustomName());

$fortune = Enchantments::FORTUNE();
$silkTouch = Enchantments::SILK_TOUCH();
$fortunePickaxe = enchanted(VanillaItems::DIAMOND_PICKAXE(), $fortune, 1);
$silkBook = enchanted(VanillaItems::ENCHANTED_BOOK(), $silkTouch, 1);
check("conflicting enchantments refuse merge", null, AnvilCalculator::calculate($fortunePickaxe, $silkBook));
$mixedBook = enchanted(clone $silkBook, $unbreaking, 1);
$partiallyMerged = AnvilCalculator::calculate($fortunePickaxe, $mixedBook);
check("compatible enchantment applies despite conflict", 1, $partiallyMerged?->output->getEnchantmentLevel($unbreaking));
check("conflicting enchantment omitted", 0, $partiallyMerged?->output->getEnchantmentLevel($silkTouch));
check("conflicting enchantment costs nothing", 1, $partiallyMerged?->levels);

$expensive = worked(VanillaItems::DIAMOND_SWORD(), 39);
check("survival rejects 40 levels", null, AnvilCalculator::calculate($expensive, $unbreakingBook));
check("creative accepts 40 levels", 40, AnvilCalculator::calculate($expensive, $unbreakingBook, creative: true)?->levels);
check("rename alone caps at 39 levels", 39, AnvilCalculator::calculate($expensive, $air, "Blade")?->levels);
$maxPenalty = worked(VanillaItems::DIAMOND_SWORD(), 2147483647);
$saturated = AnvilCalculator::calculate($maxPenalty, $unbreakingBook, creative: true);
check("levels saturate to Bedrock int", 2147483647, $saturated?->levels);
check("penalty saturates to Bedrock int", 2147483647, $saturated?->output->getNamedTag()->getInt("RepairCost"));

if ($failures === 0) {
	echo "OK   anvil calculation, repairs, XP and enchantments\n";
}
exit($failures === 0 ? 0 : 1);
