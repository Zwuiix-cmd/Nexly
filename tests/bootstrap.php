<?php

/*
 * Boots Axolotl's PocketMine without a server, for the test scripts.
 */

declare(strict_types=1);

// Axolotl's CoreConstants assumes that PocketMine is the Composer root.
$vendor = dirname(__DIR__) . '/vendor/';
$axolotl = $vendor . 'axolotl-pm/';
define('pocketmine\_CORE_CONSTANTS_INCLUDED', true);
define('pocketmine\PATH', $axolotl . 'pocketmine-mp/');
define('pocketmine\RESOURCE_PATH', pocketmine\PATH . 'resources/');
define('pocketmine\LOCALE_DATA_PATH', pocketmine\RESOURCE_PATH . 'translations/');
define('pocketmine\BEDROCK_DATA_PATH', $axolotl . 'bedrock-data/');
define('pocketmine\BEDROCK_BLOCK_UPGRADE_SCHEMA_PATH', $axolotl . 'bedrock-block-upgrade-schema/');
define('pocketmine\BEDROCK_ITEM_UPGRADE_SCHEMA_PATH', $axolotl . 'bedrock-item-upgrade-schema/');
define('pocketmine\COMPOSER_AUTOLOADER_PATH', $vendor . 'autoload.php');
require pocketmine\COMPOSER_AUTOLOADER_PATH;
pocketmine\network\mcpe\convert\TypeConverter::setInstance(new pocketmine\network\mcpe\convert\TypeConverter(true));

error_reporting(E_ALL);
