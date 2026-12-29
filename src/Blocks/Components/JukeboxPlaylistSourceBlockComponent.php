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

namespace Nexly\Blocks\Components;

use Attribute;
use pocketmine\nbt\tag\CompoundTag;

/**
 * Enables this block's compatible single container as the playlist source for
 * a jukebox directly below it (Bedrock 1.26.70+).
 */
#[Attribute(Attribute::TARGET_CLASS)]
class JukeboxPlaylistSourceBlockComponent extends BlockComponent
{
	public function getName() : string
	{
		return BlockComponentIds::JUKEBOX_PLAYLIST_SOURCE;
	}

	public function toNBT() : CompoundTag
	{
		return CompoundTag::create();
	}
}
