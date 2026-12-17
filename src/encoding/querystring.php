<?php namespace Obie\Encoding;

class Querystring {
	const BEGIN = '?';
	const DELIMITER = '&';
	const VALUE_SEPARATOR = '=';

	const NUMERIC_TYPE_INDEXED = 0;
	const NUMERIC_TYPE_BRACKETS = 1;
	const NUMERIC_TYPE_APPEND = 2;

	protected const PLACEHOLDER_ESCAPE = '__ESC__';
	protected const PLACEHOLDER_DOT = '__DOT__';
	protected const PLACEHOLDER_SPACE = '__SPC__';
	protected const PLACEHOLDER_REPLACE_INPUT = [
		self::PLACEHOLDER_ESCAPE => self::PLACEHOLDER_ESCAPE . self::PLACEHOLDER_ESCAPE,
		self::PLACEHOLDER_DOT => self::PLACEHOLDER_ESCAPE . self::PLACEHOLDER_DOT,
		self::PLACEHOLDER_SPACE => self::PLACEHOLDER_ESCAPE . self::PLACEHOLDER_SPACE,
		'.' => self::PLACEHOLDER_DOT,
		'%2E' => self::PLACEHOLDER_DOT,
		'+' => self::PLACEHOLDER_SPACE,
		' ' => self::PLACEHOLDER_SPACE,
		'%20' => self::PLACEHOLDER_SPACE,
	];
	protected const PLACEHOLDER_REPLACE_OUTPUT = [
		'/(?<!' . self::PLACEHOLDER_ESCAPE . ')' . self::PLACEHOLDER_DOT . '/' => '.',
		'/(?<!' . self::PLACEHOLDER_ESCAPE . ')' . self::PLACEHOLDER_SPACE . '/' => ' ',
		'/' . self::PLACEHOLDER_ESCAPE . self::PLACEHOLDER_DOT . '/' => self::PLACEHOLDER_DOT,
		'/' . self::PLACEHOLDER_ESCAPE . self::PLACEHOLDER_SPACE . '/' => self::PLACEHOLDER_SPACE,
	];

	protected static function transformOutputRecursively(array &$input) {
		$keys = array_keys($input);
		foreach ($keys as $key) {
			$new_key = preg_replace(
				array_keys(self::PLACEHOLDER_REPLACE_OUTPUT),
				array_values(self::PLACEHOLDER_REPLACE_OUTPUT),
				$key,
			);
			if ($new_key !== $key) {
				$input[$new_key] = $input[$key];
				unset($input[$key]);
			}
			// recurse into value
			if (is_array($input[$new_key])) {
				static::transformOutputRecursively($input[$new_key]);
			}
		}
	}

	public static function decode(string $qs): array {
		// get last possible query string,
		// in case invalid input or a full URL is passed
		$qs_pos = strrpos($qs, self::BEGIN);
		if ($qs_pos !== false) {
			$qs = substr($qs, $qs_pos + 1);
		}

		// ensure explode has valid input
		if (strlen($qs) === 0) return [];

		// replace punctuation in keys
		// case 1: "foo.bar=1" => ['foo.bar' => '1']
		// case 2: "foo.[.bar]=1" => ['foo.' => ['.bar' => '1']]
		$pairs = explode(self::DELIMITER, $qs);
		foreach (array_keys($pairs) as $i) {
			$kv = explode(self::VALUE_SEPARATOR, $pairs[$i], 2);
			$kv[0] = str_ireplace(
				array_keys(self::PLACEHOLDER_REPLACE_INPUT),
				array_values(self::PLACEHOLDER_REPLACE_INPUT),
				$kv[0],
			);
			$pairs[$i] = implode(self::VALUE_SEPARATOR, $kv);
		}

		// properly handle duplicate keys
		// case 1: "foo=1&foo"         => ['foo' => ['1', '']]
		// case 2: "foo[0]=1&foo[0]=2" => ['foo' => '1', '2']
		// case 3: "foo[a]=1&foo[a]=2" => ['foo' => ['a' => ['1', '2']]]
		//
		// note: explode should be faster than strtok:
		// https://www.php.net/manual/en/function.strtok.php#115124
		$kv = array_merge_recursive(...array_map(function($v) {
			parse_str($v, $pair);
			return $pair;
		}, $pairs));

		// replace punctuation
		static::transformOutputRecursively($kv);

		return $kv;
	}

	public static function encode(array $data, int $numeric_type = self::NUMERIC_TYPE_INDEXED): string {
		$qs = http_build_query($data, '', self::DELIMITER, PHP_QUERY_RFC3986);
		return match ($numeric_type) {
			self::NUMERIC_TYPE_BRACKETS => preg_replace('/%5B[0-9]+%5D/', '%5B%5D', $qs),
			self::NUMERIC_TYPE_APPEND => preg_replace('/%5B[0-9]+%5D/', '', $qs),
			default => $qs,
		};
	}
}