<?php
/**
 * POST api/insert.php
 * Header:  X-API-Key: <api_key aus config.php>
 * Body:    {"temp": 85.4}                          nur Saunatemperatur
 *          {"temp": 85.4, "room": 22, "hum": 48}   zusätzlich Vorraum (DHT11)
 *
 * Speichert eine Messung. Der Zeitstempel wird hier beim Empfang gesetzt.
 * «room» (Temperatur im Vorraum in °C) und «hum» (Luftfeuchtigkeit in %) sind
 * freiwillig: Fehlt ein Feld oder ist es null, wird dafür nichts gespeichert.
 * Ein ESP32 ohne DHT11 sendet weiter wie bisher.
 * Antwort: 201 {"ok": true, "id": 123, "ts": 1762184400000, "temp": 85.4, "room": 22, "hum": 48}
 */

declare(strict_types=1);

require __DIR__ . '/../lib/bootstrap.php';

Http::api();
Http::requireMethod('POST');

$expected = (string) Config::get('api_key', '');
if ($expected === '' || str_starts_with($expected, 'HIER-')) {
    throw new HttpException(500, 'api_key_missing', 'In config.php ist noch kein API-Key eingetragen.');
}

// Je nach PHP-Betriebsart kommt der Header unter einem anderen Namen an.
$provided = $_SERVER['HTTP_X_API_KEY'] ?? $_SERVER['REDIRECT_HTTP_X_API_KEY'] ?? '';
if ($provided === '' && function_exists('getallheaders')) {
    foreach (getallheaders() as $name => $value) {
        if (strcasecmp($name, 'X-API-Key') === 0) {
            $provided = (string) $value;
            break;
        }
    }
}
if (!is_string($provided) || !hash_equals($expected, $provided)) {
    throw new HttpException(401, 'invalid_api_key', 'Der API-Key fehlt oder ist falsch.');
}

$raw = file_get_contents('php://input', false, null, 0, 4096);
try {
    $data = json_decode($raw === false ? '' : $raw, true, 8, JSON_THROW_ON_ERROR);
} catch (JsonException) {
    throw new HttpException(400, 'invalid_json', 'Der Inhalt ist kein gültiges JSON. Erwartet wird z. B. {"temp": 85.4}.');
}

$temp = is_array($data) ? ($data['temp'] ?? null) : null;
if (is_string($temp) && is_numeric($temp)) {
    $temp = (float) $temp;
}
if (!is_int($temp) && !is_float($temp)) {
    throw new HttpException(422, 'invalid_temp', 'Das Feld «temp» fehlt oder ist keine Zahl.');
}
$temp = (float) $temp;
if (!is_finite($temp) || $temp < -40 || $temp > 150) {
    throw new HttpException(422, 'temp_out_of_range', 'Die Temperatur muss zwischen -40 und 150 °C liegen.');
}

/**
 * Liest einen freiwilligen Zahlenwert aus dem Body. Alles Unsinnige wird zu
 * null, statt einen Fehler auszulösen: Ein gestörter Vorraumsensor soll nie
 * verhindern, dass die Saunatemperatur gespeichert wird.
 */
$optional = static function (mixed $value, float $min, float $max): ?float {
    if (is_string($value) && is_numeric($value)) {
        $value = (float) $value;
    }
    if (!is_int($value) && !is_float($value)) {
        return null;
    }
    $value = (float) $value;
    return is_finite($value) && $value >= $min && $value <= $max ? $value : null;
};

// Vorraum (DHT11): beide Werte sind freiwillig.
$room = $optional(is_array($data) ? ($data['room'] ?? null) : null, -40, 80);
$hum  = $optional(is_array($data) ? ($data['hum'] ?? null) : null, 0, 100);

$now = time();
$id = Measurements::insert($temp, $now, $room, $hum);

Http::json([
    'ok'   => true,
    'id'   => $id,
    'ts'   => Time::ms($now),
    'temp' => round($temp, 2),
    'room' => $room !== null ? round($room, 2) : null,
    'hum'  => $hum !== null ? round($hum, 2) : null,
], 201);
