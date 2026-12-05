<?php

namespace App\Support;

use RuntimeException;

/**
 * Police TrueType (`.ttf`) mise au format EOT (Embedded OpenType, version 0x00020001, sans compression ni chiffrement) : celui
 * des polices incluses dans un PPTX (`ppt/fonts/*.fntdata`, PptxFonts, KAN-128). Un en-tête tiré des tables `OS/2`, `head` et
 * `name` de la police (graisse, italique, droits d'inclusion, jeux de caractères, noms), puis le fichier TTF tel quel.
 */
final class TrueTypeFont
{
    private const int EOT_VERSION = 0x00020001;

    private const int EOT_MAGIC = 0x504C;

    // Jeu de caractères de Windows : celui par défaut (DEFAULT_CHARSET)
    private const int DEFAULT_CHARSET = 1;

    // Noms repris dans l'en-tête, dans son ordre : famille, style, version, nom complet
    private const array NAME_IDS = [1, 2, 5, 4,];

    /**
     * @param  array<string, string>  $tables  tables lues, par étiquette
     */
    private function __construct(private string $data, private array $tables) {}

    public static function fromFile(string $path): self
    {
        $data = is_file($path) ? file_get_contents($path) : false;

        if ($data === false) {
            throw new RuntimeException("Police illisible : {$path}.");
        }

        return self::parse($data);
    }

    public static function parse(string $data): self
    {
        $version = substr($data, 0, 4);

        if (strlen($data) < 12 || ($version !== "\x00\x01\x00\x00" && $version !== 'true')) {
            throw new RuntimeException('Police TrueType attendue.');
        }

        $count = unpack('n', $data, 4)[1];

        if (strlen($data) < 12 + 16 * $count) {
            throw new RuntimeException('Police TrueType tronquée.');
        }

        $tables = [];

        for ($index = 0; $index < $count; $index++) {
            $entry = unpack('a4tag/Nchecksum/Noffset/Nlength', $data, 12 + 16 * $index);

            if ($entry['offset'] + $entry['length'] > strlen($data)) {
                throw new RuntimeException("Table {$entry['tag']} hors du fichier.");
            }

            $tables[$entry['tag']] = substr($data, $entry['offset'], $entry['length']);
        }

        foreach (['OS/2', 'head', 'name',] as $tag) {
            if (!isset($tables[$tag])) {
                throw new RuntimeException("Table {$tag} absente de la police.");
            }
        }

        return new self($data, $tables);
    }

    // Nom de la table `name` (Windows, Unicode ; anglais des États-Unis d'abord) : « Cormorant Garamond », « Bold »…
    public function name(int $nameId): string
    {
        return mb_convert_encoding($this->nameUtf16Le($nameId), 'UTF-8', 'UTF-16LE');
    }

    // Classification PANOSE (10 octets de la table `OS/2`) en hexadécimal, comme l'attend `p:font` d'un PPTX
    public function panose(): string
    {
        return strtoupper(bin2hex(substr($this->tables['OS/2'], 32, 10)));
    }

    public function toEmbeddedOpenType(): string
    {
        $os2 = $this->tables['OS/2'];
        $os2Version = unpack('n', $os2)[1];
        $names = '';

        foreach (self::NAME_IDS as $nameId) {
            $name = $this->nameUtf16Le($nameId);
            $names .= pack('vv', 0, strlen($name)).$name;
        }

        $header = pack('VVV', strlen($this->data), self::EOT_VERSION, 0)
            .substr($os2, 32, 10)
            .pack('CC', self::DEFAULT_CHARSET, unpack('n', $os2, 62)[1] & 1)
            .pack('V', unpack('n', $os2, 4)[1])
            .pack('vv', unpack('n', $os2, 8)[1], self::EOT_MAGIC)
            .pack('V4', ...array_values(unpack('N4', $os2, 42)))
            .pack('V2', ...($os2Version >= 1 ? array_values(unpack('N2', $os2, 78)) : [0, 0,]))
            .pack('V', unpack('N', $this->tables['head'], 8)[1])
            .pack('V4', 0, 0, 0, 0)
            .$names
            // Padding5, puis RootString vide : aucune restriction d'adresse
            .pack('vv', 0, 0);

        return pack('V', 4 + strlen($header) + strlen($this->data)).$header.$this->data;
    }

    // Les noms sont rangés en UTF-16 gros-boutiste ; l'EOT les veut petit-boutistes
    private function nameUtf16Le(int $nameId): string
    {
        $table = $this->tables['name'];
        $header = unpack('nformat/ncount/nstringOffset', $table);
        $found = null;

        for ($index = 0; $index < $header['count']; $index++) {
            $record = unpack('nplatform/nencoding/nlanguage/nname/nlength/noffset', $table, 6 + 12 * $index);

            if ($record['platform'] !== 3 || $record['encoding'] !== 1 || $record['name'] !== $nameId) {
                continue;
            }

            $value = substr($table, $header['stringOffset'] + $record['offset'], $record['length']);

            if ($record['language'] === 0x0409) {
                $found = $value;

                break;
            }

            $found ??= $value;
        }

        return $found === null ? '' : self::swapBytes($found);
    }

    private static function swapBytes(string $utf16): string
    {
        $swapped = '';

        for ($index = 0; $index + 1 < strlen($utf16); $index += 2) {
            $swapped .= $utf16[$index + 1].$utf16[$index];
        }

        return $swapped;
    }
}
