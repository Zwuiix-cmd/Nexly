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

namespace Nexly\Blocks\Permutations;

use pocketmine\nbt\tag\Tag;
use UnexpectedValueException;
use function abs;
use function ceil;
use function count;
use function floor;
use function fmod;
use function implode;
use function is_finite;
use function is_float;
use function is_numeric;
use function is_string;
use function max;
use function min;
use function pack;
use function pow;
use function preg_match_all;
use function round;
use function str_starts_with;
use function strtolower;
use function strtr;
use function substr;
use function trim;
use function unpack;

/**
 * Side-effect-free block permutation conditions. Invalid expressions never override the base component.
 */
final class StateCondition
{
	private const TOKEN = <<<'REGEX'
~\G\s*+('(?:[^'\\]++|\\.)*+'|(?:\d++(?:\.\d*+)?|\.\d++)(?:e[+-]?\d++)?|[a-z_][a-z0-9_.]*+|==|!=|<=|>=|&&|\|\||[!<>+*/(),?:-])~i
REGEX;

	private const PRECEDENCE = [
		'?' => 1, '||' => 2, '&&' => 3, '==' => 4, '!=' => 4,
		'<' => 5, '<=' => 5, '>' => 5, '>=' => 5,
		'+' => 6, '-' => 6, '*' => 7, '/' => 7,
	];

	private int $offset = 0;

	/** @param list<string> $tokens
	 *  @param array<string, Tag> $states */
	private function __construct(private array $tokens, private array $states) {}

	/** @param array<string, Tag> $states Named tags from the serialized Bedrock state. */
	public static function matches(string $expression, array $states) : bool
	{
		$expression = trim($expression);
		if (!preg_match_all(self::TOKEN, $expression, $matches) || implode('', $matches[0]) !== $expression) {
			return false;
		}
		$parser = new self($matches[1], $states);
		try {
			$value = $parser->expression();
			return $parser->offset === count($parser->tokens) && is_float($value) && $value !== 0.0;
		} catch (UnexpectedValueException) {
			return false;
		}
	}

	private function take(string $token) : bool
	{
		if (($this->tokens[$this->offset] ?? null) !== $token) {
			return false;
		}
		++$this->offset;
		return true;
	}

	private function expect(string $token) : void
	{
		if (!$this->take($token)) {
			throw new UnexpectedValueException("Expected $token");
		}
	}

	private function expression(int $min = 1, int $depth = 0) : float|string
	{
		if ($depth > 128) {
			throw new UnexpectedValueException("Too many nested expressions");
		}
		$left = $this->operand($depth + 1);
		while (($precedence = self::PRECEDENCE[$op = $this->tokens[$this->offset] ?? ''] ?? 0) >= $min) {
			++$this->offset;
			// Parse all branches so an unsupported query cannot hide behind a true operand.
			if ($op === '?') {
				$yes = $this->expression(1, $depth + 1);
				$no = $this->take(':') ? $this->expression(1, $depth + 1) : 0.0;
				$left = self::numeric($left) !== 0.0 ? $yes : $no;
				continue;
			}
			$right = $this->expression($precedence + 1, $depth + 1);
			if ($op === '==' || $op === '!=') {
				$left = (float) (($left === $right) === ($op === '=='));
				continue;
			}
			$a = self::numeric($left);
			$b = self::numeric($right);
			$left = self::number(match ($op) {
				'||' => (float) ($a || $b),
				'&&' => (float) ($a && $b),
				'<' => (float) ($a < $b),
				'>' => (float) ($a > $b),
				'<=' => (float) ($a <= $b),
				'>=' => (float) ($a >= $b),
				'+' => $a + $b,
				'-' => $a - $b,
				'*' => $a * $b,
				'/' => $b === 0.0 ? 0.0 : $a / $b,
			});
		}
		return $left;
	}

	private static function numeric(float|string $value) : float
	{
		return is_float($value) ? $value : throw new UnexpectedValueException("Expected a numeric operand");
	}

	private static function number(float $value) : float
	{
		// Molang numbers are single precision, including intermediate arithmetic.
		$result = unpack('g', pack('g', $value))[1];
		return is_finite($result) ? $result : 0.0;
	}

	private static function unquote(string $token) : string
	{
		if (!str_starts_with($token, "'")) {
			throw new UnexpectedValueException("Expected a quoted string");
		}
		return strtr(substr($token, 1, -1), ["\\'" => "'", "\\\\" => "\\"]);
	}

	private function operand(int $depth) : float|string
	{
		$token = $this->tokens[$this->offset++] ?? throw new UnexpectedValueException("Missing operand");
		if ($token === '(') {
			$value = $this->expression(1, $depth);
			$this->expect(')');
			return $value;
		}
		if ($token === '!' || $token === '-' || $token === '+') {
			$value = self::numeric($this->expression(8, $depth));
			return match ($token) {
				'!' => (float) !$value,
				'-' => -$value,
				'+' => $value,
			};
		}
		if ($token[0] === "'") {
			return self::unquote($token);
		}
		if (is_numeric($token)) {
			return self::number((float) $token);
		}
		$name = strtolower($token);
		if ($name === 'true' || $name === 'false') {
			return (float) ($name === 'true');
		}
		$this->expect('(');
		if ($name === 'q.block_state' || $name === 'query.block_state') {
			$key = self::unquote($this->tokens[$this->offset++] ?? '');
			$this->expect(')');
			$state = $this->states[$key] ?? throw new UnexpectedValueException("Unknown block state");
			$value = $state->getValue();
			return is_string($value) ? $value : self::number((float) $value);
		}
		$args = [];
		do {
			$args[] = self::numeric($this->expression(1, $depth));
		} while ($this->take(','));
		$this->expect(')');
		return self::number(match ([$name, count($args)]) {
			['math.abs', 1] => abs($args[0]),
			['math.round', 1] => round($args[0]),
			['math.floor', 1] => floor($args[0]),
			['math.ceil', 1] => ceil($args[0]),
			['math.min', 2] => min(...$args),
			['math.max', 2] => max(...$args),
			['math.mod', 2] => $args[1] === 0.0 ? 0.0 : fmod(...$args),
			['math.pow', 2] => pow(...$args),
			['math.clamp', 3] => min(max($args[0], $args[1]), $args[2]),
			default => throw new UnexpectedValueException("Unsupported function or argument count"),
		});
	}
}
