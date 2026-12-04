<?php

declare(strict_types=1);

namespace Britt\Lang;

use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\utils\Config;
use pocketmine\utils\ConfigLoadException;
use pocketmine\utils\TextFormat;
use function array_keys;
use function basename;
use function explode;
use function glob;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_string;
use function str_replace;
use function strtolower;
use function strtr;

/**
 * Player-facing messages, loaded from the lang folder.
 *
 * Each file in the plugin's lang folder is a language, named after its code (en.yml, es.yml, pt_br.yml...).
 * Missing messages fall back to the configured language, then to the English bundled with the plugin.
 */
final class Lang{

	public const FALLBACK = "en";

	/**
	 * @param string[][] $languages language code => message key => message (colour codes already applied)
	 * @phpstan-param array<string, array<string, string>> $languages
	 */
	private function __construct(
		private readonly array $languages,
		private readonly string $defaultLanguage,
		private readonly bool $playerLanguage
	){}

	/**
	 * @param string $folder           the plugin's lang folder, ending with a slash
	 * @param string $bundledEnglish   the en.yml bundled with the plugin, used for missing messages
	 * @param string $defaultLanguage  language for the console and players without a matching file
	 * @param bool   $playerLanguage   whether players see their game's language when there is a file for it
	 *
	 * @throws ConfigLoadException if a language file isn't valid YAML
	 */
	public static function load(string $folder, string $bundledEnglish, string $defaultLanguage, bool $playerLanguage, \Logger $logger) : self{
		$languages = [self::FALLBACK => self::readFile($bundledEnglish)];
		$files = glob($folder . "*.yml");
		foreach($files === false ? [] : $files as $file){
			$code = self::normalizeCode(basename($file, ".yml"));
			$languages[$code] = self::readFile($file) + ($languages[$code] ?? []);
		}
		$defaultLanguage = self::normalizeCode($defaultLanguage);
		if(!isset($languages[$defaultLanguage])){
			$logger->warning("config.yml: there is no lang/$defaultLanguage.yml, so English is used.");
			$defaultLanguage = self::FALLBACK;
		}
		return self::fromMessages($languages, $defaultLanguage, $playerLanguage);
	}

	/**
	 * @param string[][] $languages language code => message key => message, with & colour codes
	 * @phpstan-param array<string, array<string, string>> $languages
	 */
	public static function fromMessages(array $languages, string $defaultLanguage = self::FALLBACK, bool $playerLanguage = false) : self{
		foreach($languages as $code => $messages){
			foreach($messages as $key => $message){
				$languages[$code][$key] = TextFormat::colorize($message);
			}
		}
		$fallback = $languages[self::FALLBACK] ?? [];
		$default = $languages[$defaultLanguage] ?? [];
		$merged = [];
		foreach($languages as $code => $messages){
			//missing messages come from the server's language, then English
			$merged[$code] = $messages + $default + $fallback;
		}
		$merged[self::FALLBACK] = $fallback;
		return new self($merged, isset($merged[$defaultLanguage]) ? $defaultLanguage : self::FALLBACK, $playerLanguage);
	}

	/**
	 * @return string[]
	 * @phpstan-return array<string, string>
	 *
	 * @throws ConfigLoadException
	 */
	private static function readFile(string $path) : array{
		$messages = [];
		self::flatten((new Config($path, Config::YAML))->getAll(), "", $messages);
		return $messages;
	}

	/**
	 * Turns nested YAML sections into dotted keys, e.g. form: {title: x} becomes "form.title" => x.
	 *
	 * @param mixed[] $data
	 * @param string[] $messages
	 * @phpstan-param array<string, string> $messages
	 */
	private static function flatten(array $data, string $prefix, array &$messages) : void{
		foreach($data as $key => $value){
			$key = $prefix . $key;
			if(is_array($value)){
				self::flatten($value, $key . ".", $messages);
			}elseif(is_string($value) || is_int($value) || is_float($value)){
				$messages[$key] = (string) $value;
			}elseif(is_bool($value)){
				$messages[$key] = $value ? "true" : "false";
			}
		}
	}

	private static function normalizeCode(string $code) : string{
		return strtolower(str_replace("-", "_", $code));
	}

	public function getDefaultLanguage() : string{
		return $this->defaultLanguage;
	}

	/**
	 * @return string[]
	 * @phpstan-return list<string>
	 */
	public function getLanguages() : array{
		return array_keys($this->languages);
	}

	/**
	 * Returns the language to use for a player or the console.
	 */
	public function getLanguageFor(?CommandSender $recipient) : string{
		if($this->playerLanguage && $recipient instanceof Player){
			//game languages look like "en_US" or "pt_BR"
			$locale = self::normalizeCode($recipient->getLocale());
			if(isset($this->languages[$locale])){
				return $locale;
			}
			$language = explode("_", $locale, 2)[0];
			if(isset($this->languages[$language])){
				return $language;
			}
		}
		return $this->defaultLanguage;
	}

	/**
	 * Returns a message in the recipient's language with its {placeholders} filled in.
	 * An empty message means it was turned off.
	 *
	 * @param CommandSender|null $recipient who the message is for; null for the server's language
	 * @param (string|int|float)[] $params
	 * @phpstan-param array<string, string|int|float> $params
	 */
	public function tr(?CommandSender $recipient, string $key, array $params = []) : string{
		return $this->get($this->getLanguageFor($recipient), $key, $params);
	}

	/**
	 * @param (string|int|float)[] $params
	 * @phpstan-param array<string, string|int|float> $params
	 */
	public function get(string $language, string $key, array $params = []) : string{
		$message = $this->languages[$language][$key] ?? $this->languages[self::FALLBACK][$key] ?? $key;
		if($params === [] || $message === ""){
			return $message;
		}
		$replacements = [];
		foreach($params as $name => $value){
			$replacements["{" . $name . "}"] = (string) $value;
		}
		return strtr($message, $replacements);
	}

	public function has(string $key) : bool{
		return isset($this->languages[self::FALLBACK][$key]);
	}

	/**
	 * Returns whether a message is turned off (left empty) in every language, so it never needs to be sent.
	 */
	public function isOff(string $key) : bool{
		foreach($this->languages as $messages){
			if(($messages[$key] ?? $key) !== ""){
				return false;
			}
		}
		return true;
	}
}
