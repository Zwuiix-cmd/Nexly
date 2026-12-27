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

declare(strict_types=1);

namespace Nexly\Blocks\Vanilla;

use Nexly\Mappings\BlockMappings;
use pocketmine\block\Block;
use pocketmine\block\Stair;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\StringTag;
use function array_pop;
use function explode;
use function preg_match;
use function strlen;
use function strspn;
use function strtolower;
use function substr;
use function trim;

/**
 * Boolean subset of Molang used by the tags field of a block descriptor.
 */
final class BlockTagExpression
{
	private const TAG = "'[a-z0-9_:./-]++'";
	private const QUERY = '~\G(?:q|query)\.(any_tag|all_tags)\s*\(\s*(' . self::TAG . '(?:\s*,\s*' . self::TAG . ')*)\s*\)~i';

	public static function matches(string $expression, Block $block, string $blockName) : bool
	{
		$entry = BlockMappings::getInstance()->getMapping($blockName)?->getEntry()->getStates()->getRoot();
		$published = [];
		if ($entry instanceof CompoundTag) {
			foreach ($entry->getListTag("blockTags", StringTag::class) ?? [] as $tag) {
				$published[$tag->getValue()] = true;
			}
		}

		// Each group is a disjunction of conjunctions. Always parse both operands,
		// even when the value is known, so a malformed branch rejects the descriptor.
		$groups = [];
		$disjunction = false;
		$conjunction = true;
		$negate = false;
		$offset = 0;
		while (true) {
			$offset += strspn($expression, " \t\r\n", $offset);
			$token = $expression[$offset] ?? null;
			if ($token === "!") {
				$negate = !$negate;
				++$offset;
				continue;
			}
			if ($token === "(") {
				$groups[] = [$disjunction, $conjunction, $negate];
				$disjunction = false;
				$conjunction = true;
				$negate = false;
				++$offset;
				continue;
			}
			if (!preg_match(self::QUERY, $expression, $match, 0, $offset)) {
				return false;
			}
			$offset += strlen($match[0]);
			$value = self::query($block, $published, strtolower($match[1]) === "all_tags", $match[2]);
			while (true) {
				$conjunction = $conjunction && ($value !== $negate);
				$negate = false;
				$offset += strspn($expression, " \t\r\n", $offset);
				$operator = substr($expression, $offset, 2);
				if ($operator === "&&" || $operator === "||") {
					if ($operator === "||") {
						$disjunction = $disjunction || $conjunction;
						$conjunction = true;
					}
					$offset += 2;
					break;
				}
				$value = $disjunction || $conjunction;
				if ($operator === "") {
					return $groups === [] && $value;
				}
				if ($operator[0] !== ")" || $groups === []) {
					return false;
				}
				[$disjunction, $conjunction, $negate] = array_pop($groups);
				++$offset;
			}
		}
	}

	/** @param array<string, true> $published */
	private static function query(Block $block, array $published, bool $all, string $arguments) : bool
	{
		foreach (explode(",", $arguments) as $argument) {
			$name = substr(trim($argument), 1, -1);
			$hasTag = isset($published[$name]) || $block->hasTypeTag($name)
				|| ($name === "minecraft:cornerable_stairs" && $block instanceof Stair);
			if ($hasTag !== $all) {
				return $hasTag;
			}
		}
		return $all;
	}
}
