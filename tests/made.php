<?php

// What several tests need: a settings file with comments and strangers, and archives, also wicked ones.
declare(strict_types=1);

function sheet(array $more = []): string
{
    $values = $more + ['ServerName' => 'My &amp; Server', 'ServerPassword' => '', 'ServerMaxPlayerCount' => '8', 'ServerVisibility' => '2', 'EACEnabled' => 'true', 'GameWorld' => 'Navezgane', 'WorldGenSeed' => 'asdf', 'WorldGenSize' => '6144', 'GameName' => 'My Game', 'GameDifficulty' => '1',
        'DayNightLength' => '60', 'DayLightLength' => '18', 'BloodMoonFrequency' => '7', 'BloodMoonRange' => '0', 'MaxSpawnedZombies' => '64', 'LandClaimSize' => '41', 'BuildCreate' => 'false', 'TelnetEnabled' => 'true', 'TelnetPort' => '8081', 'TelnetPassword' => 'hidden-word', 'WebDashboardEnabled' => 'false', 'NewThing' => 'as it is', 'NewSecretToken' => 'hidden-token'];
    $text = "<?xml version=\"1.0\"?>\r\n<ServerSettings>\r\n\t<!-- <property name=\"ServerName\" value=\"in a comment\"/> -->\r\n";
    foreach ($values as $name => $value) {
        $text .= "\t<property name=\"$name\"\t\tvalue=\"$value\"/>\t<!-- about $name -->\r\n";
    }

    return $text."</ServerSettings>\r\n";
}

/** @param array<string, string> $files */
function archive(array $files, ?callable $more = null): string
{
    $path = tempnam('/tmp', 'sevend');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($files as $name => $text) {
        $zip->addFromString($name, $text);
    }
    $more && $more($zip);
    $zip->close();
    $bytes = (string) file_get_contents($path);
    unlink($path);

    return $bytes;
}

function about(string $name, string $compat = 'V9'): string
{
    return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<xml>\n<Name value=\"$name\"/><DisplayName value=\"$name &lt;b&gt;\"/><Version value=\"1.2\" compat=\"$compat\"/><Author value=\"Somebody\"/><Description value=\"What it does\"/></xml>";
}
