<?php

declare(strict_types=1);

namespace SevenDays;

/**
 * What is known about the settings: where they stand in the form, limits, choices, the usual value. Which settings there are is decided by the
 * server's own serverconfig.xml, so one that comes with a new version appears by itself, under its own name.
 * Usual values: the serverconfig.xml LinuxGSM ships. The names of the choices: from hosts' guides, see README.
 */
final class Facts
{
    /** Each of these has words in every language. */
    public const array GROUPS = [
        'server' => ['ServerName', 'ServerDescription', 'ServerWebsiteURL', 'ServerPassword', 'ServerLoginConfirmationText', 'Region', 'Language', 'ServerMaxPlayerCount', 'ServerReservedSlots', 'ServerAdminSlots', 'ServerVisibility', 'ServerAllowCrossplay', 'EACEnabled'],
        'world' => ['GameWorld', 'WorldGenSeed', 'WorldGenSize', 'GameName'],
        'rules' => ['GameDifficulty', 'XPMultiplier', 'BlockDamagePlayer', 'BlockDamageAI', 'BlockDamageAIBM', 'DayNightLength', 'DayLightLength', 'BiomeProgression', 'StormFreq', 'PlayerSafeZoneLevel', 'PlayerSafeZoneHours', 'BuildCreate', 'PlayerKillingMode', 'PartySharedKillRange'],
        'moon' => ['BloodMoonFrequency', 'BloodMoonRange', 'BloodMoonWarning', 'BloodMoonEnemyCount', 'ZombieBMMove'],
        'zombies' => ['EnemySpawnMode', 'EnemyDifficulty', 'ZombieFeralSense', 'ZombieMove', 'ZombieMoveNight', 'ZombieFeralMove', 'MaxSpawnedZombies', 'MaxSpawnedAnimals', 'BedrollDeadZoneSize', 'BedrollExpiryTime'],
        'loot' => ['LootAbundance', 'LootRespawnDays', 'AirDropFrequency', 'AirDropMarker', 'DropOnDeath', 'DropOnQuit', 'DeathPenalty'],
        'claims' => ['LandClaimCount', 'LandClaimSize', 'LandClaimDeadZone', 'LandClaimExpiryTime', 'LandClaimDecayMode', 'LandClaimOnlineDurabilityModifier', 'LandClaimOfflineDurabilityModifier', 'LandClaimOfflineDelay'],
        'technical' => ['ServerPort', 'ServerMaxAllowedViewDistance', 'ServerMaxWorldTransferSpeedKiBs', 'MaxChunkAge', 'SaveDataLimit', 'TelnetEnabled', 'TelnetPort', 'TelnetPassword', 'WebDashboardEnabled', 'WebDashboardPort', 'EnableMapRendering'],
    ];

    /** They only count when a world or a saved game is made; another one here begins another game. */
    public const array WORLD = ['GameWorld', 'WorldGenSeed', 'WorldGenSize', 'GameName'];

    public const array SWITCHES = ['ServerAllowCrossplay', 'EACEnabled', 'BiomeProgression', 'BuildCreate', 'EnemySpawnMode', 'AirDropMarker', 'TelnetEnabled', 'WebDashboardEnabled', 'EnableMapRendering', 'IgnoreEOSSanctions', 'PersistentPlayerProfiles', 'DynamicMeshEnabled', 'DynamicMeshLandClaimOnly', 'TerminalWindowEnabled'];

    /** Every choice has words. A value that is not here stays possible where the file has it already. */
    public const array CHOICES = ['GameDifficulty' => 5, 'ServerVisibility' => 2, 'PlayerKillingMode' => 3, 'EnemyDifficulty' => 1, 'ZombieFeralSense' => 3, 'ZombieMove' => 4, 'ZombieMoveNight' => 4, 'ZombieFeralMove' => 4, 'ZombieBMMove' => 4,
        'DropOnDeath' => 4, 'DropOnQuit' => 3, 'DeathPenalty' => 3, 'LandClaimDecayMode' => 2];

    /** Whole numbers: least, most, usual. Without a limit of the game a wide one, so that a slip of the finger is noticed. */
    public const array NUMBERS = [
        'ServerMaxPlayerCount' => [1, 128, 8], 'ServerReservedSlots' => [0, 128, null], 'ServerAdminSlots' => [0, 128, null], 'WorldGenSize' => [2048, 16384, 6144],
        'XPMultiplier' => [0, 10000, 100], 'BlockDamagePlayer' => [0, 10000, 100], 'BlockDamageAI' => [0, 10000, 100], 'BlockDamageAIBM' => [0, 10000, 100], 'DayNightLength' => [10, 1440, 60], 'DayLightLength' => [0, 24, 18], 'StormFreq' => [0, 1000, null],
        'PlayerSafeZoneLevel' => [0, 300, null], 'PlayerSafeZoneHours' => [0, 1000, null], 'PartySharedKillRange' => [0, 100_000, null], 'BloodMoonFrequency' => [0, 365, 7], 'BloodMoonRange' => [0, 365, 0], 'BloodMoonWarning' => [-1, 24, null], 'BloodMoonEnemyCount' => [0, 64, 8],
        'MaxSpawnedZombies' => [0, 1000, 64], 'MaxSpawnedAnimals' => [0, 1000, 50], 'BedrollDeadZoneSize' => [0, 1000, null], 'BedrollExpiryTime' => [0, 10000, null], 'LootAbundance' => [0, 10000, 100], 'LootRespawnDays' => [-1, 1000, 7], 'AirDropFrequency' => [0, 10000, 72],
        'LandClaimCount' => [0, 100, null], 'LandClaimSize' => [1, 501, 41], 'LandClaimDeadZone' => [0, 1000, null], 'LandClaimExpiryTime' => [0, 10000, 7], 'LandClaimOnlineDurabilityModifier' => [0, 1000, null], 'LandClaimOfflineDurabilityModifier' => [0, 1000, null], 'LandClaimOfflineDelay' => [0, 100_000, null],
        'ServerPort' => [1, 65535, null], 'TelnetPort' => [1, 65535, 8081], 'WebDashboardPort' => [1, 65535, null], 'ServerMaxAllowedViewDistance' => [6, 12, null], 'ServerMaxWorldTransferSpeedKiBs' => [0, 1_000_000, null], 'MaxChunkAge' => [-1, 100_000, null], 'SaveDataLimit' => [-1, 100_000_000, null],
    ];

    public const array USUAL = ['GameDifficulty' => '1', 'ServerVisibility' => '2', 'GameWorld' => 'Navezgane', 'PlayerKillingMode' => '3', 'DropOnDeath' => '1', 'DeathPenalty' => '1', 'EACEnabled' => 'true', 'BuildCreate' => 'false', 'WebDashboardEnabled' => 'false', 'TelnetEnabled' => 'true'];

    /** Where the game keeps its files. Changed here, this page and the game would look in different places. */
    public const array SHUT = ['UserDataFolder', 'SaveGameFolder', 'AdminFileName'];

    public static function group(string $id): string
    {
        return array_find_key(self::GROUPS, fn (array $names): bool => in_array($id, $names, true)) ?? 'silent';
    }

    /** A setting that must never reach the browser, also one that comes with a later version. */
    public static function secret(string $id): bool
    {
        return preg_match('/password|secret|token/i', $id) === 1;
    }

    public static function kind(string $id, string $now): string
    {
        return match (true) {
            self::secret($id) => 'secret',
            isset(self::CHOICES[$id]) => 'choice',
            isset(self::NUMBERS[$id]) => 'whole',
            in_array($id, self::SWITCHES, true), preg_match('/^(true|false)$/i', $now) === 1 => 'switch',
            default => 'text',
        };
    }

    public static function usual(string $id): ?string
    {
        return self::USUAL[$id] ?? (isset(self::NUMBERS[$id][2]) ? (string) self::NUMBERS[$id][2] : null);
    }
}
