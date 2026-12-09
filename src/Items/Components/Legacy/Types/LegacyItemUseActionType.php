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

namespace Nexly\Items\Components\Legacy\Types;

enum LegacyItemUseActionType : int
{
	case CHORUS_TELEPORT = 0;
	case SUSPICIOUS_STEW = 1;
	case NONE = -1;

	/**
	 * Get the integer value of the use action type.
	 */
	public function getValue() : int
	{
		return $this->value;
	}
}
