# lbcdev/schedule-core

🚧 **Pre-1.0** · PHP 8.2 o superior · MIT

Núcleo PHP de la suite `lbcdev-schedule-suite` para definir horarios de oficinas y ofrecer huecos con capacidad. Se puede usar directamente en Turnómetro o desde las integraciones de Laravel y Filament. Funciona sin framework, ORM ni base de datos.

```bash
composer require lbcdev/schedule-core
```

## Semana de trabajo

Los días siguen ISO 8601, del lunes (1) al domingo (7). Un día puede ser `Closed`, `AllDay` o `Custom`. Los días omitidos quedan cerrados. Una semana sin aperturas equivale a «Sin horario».

```php
use LBCDev\ScheduleCore\ValueObjects\DaySchedule;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;

$week = new WeeklySchedule([
    1 => DaySchedule::custom(['09:00-14:00']),
    6 => DaySchedule::custom(['10:00-13:00']),
]);
$week = $week->copyDay(1, [2, 3, 4, 5]);

echo $week->summary();     // L–V 09:00–14:00; S 10:00–13:00
echo $week->summary('en'); // Mon–Fri 09:00–14:00; Sat 10:00–13:00
$bounds = $week->openingRange(); // [9, 14]
```

Los objetos son inmutables. `openingRange()` redondea la primera apertura hacia abajo y el último cierre hacia arriba en horas enteras desde la medianoche del día propietario. Devuelve `null` para una semana vacía. Un día completo aporta `[0, 24]` y las noches pueden ampliar el límite superior. El resumen omite días cerrados y agrupa días consecutivos idénticos. Los idiomas desconocidos usan español.

Cada `TimeRange` incluye el inicio y excluye el final. Acepta minutos desde medianoche o `TimeRange::fromStrings('09:00', '14:00')`. El formato exige dos dígitos por componente y permite `24:00` como cierre. Un día personalizado exige al menos una franja. Se ordenan por inicio y se rechazan solapes. Las contiguas se conservan hasta llamar a `$day->merged()`.

Los errores de horario lanzan `InvalidScheduleException`. Usa `getErrorCode()` para traducirlos y `$error->context` para localizar los datos implicados. Por ejemplo, `overlap` incluye ambas franjas en `context['ranges']`.

## Franjas nocturnas

`DaySchedule::custom(['22:00-02:00'])` del viernes pertenece íntegramente al viernes. El resumen muestra `V 22:00–02:00` y, si es la única franja, `openingRange()` devuelve `[22, 26]`. Los minutos van de 1320 a 1560. Para consultar la 01:00 del sábado en el día propietario se usa `$friday->isOpenAt(1500)`. Para un instante real se usa `$schedule->isOpenAt($instant)`.

`crossesMidnight()` indica si hay minutos en el día siguiente y `tailMinutes()` devuelve cuántos (120 en el ejemplo). Desde una apertura posterior a las 00:00, cerrar a las 00:00 equivale a cerrar a las 24:00, sin cola. Inicio y fin iguales son inválidos. Para 24 horas usa `00:00-24:00`. La semana rechaza solapes con el día siguiente, incluido domingo a lunes. Las franjas contiguas pueden fusionarse si el resultado sigue siendo una franja válida.

Cerrar el sábado por festivo conserva la cola del viernes. Cerrar el viernes elimina su noche y conserva la cola del jueves. Si un cambio de horario produce franjas coincidentes, el motor consulta la unión de las aperturas. Cada hueco conserva su día propietario.

## JSON semanal

`WeeklySchedule::fromArray()` admite mapas parciales como este. `toArray()` siempre emite las siete claves en orden ISO. Solo `custom` almacena pares de horas. En memoria, `allDay()->ranges()` proporciona la franja completa.

```json
{
  "1": {"type": "custom", "ranges": [["09:00", "14:00"], ["16:00", "18:00"]]},
  "2": {"type": "all_day", "ranges": []},
  "7": {"type": "closed", "ranges": []}
}
```

```php
$json = json_encode($week->toArray(), JSON_THROW_ON_ERROR);
$restored = WeeklySchedule::fromArray(json_decode($json, true, flags: JSON_THROW_ON_ERROR));
```

## Excepciones y zona horaria

```php
use LBCDev\ScheduleCore\Schedule;
use LBCDev\ScheduleCore\ValueObjects\ScheduleException;

$schedule = new Schedule($week, [
    new ScheduleException('2025-01-06', DaySchedule::closed(), 'Festivo'),
    new ScheduleException('2025-01-12', DaySchedule::custom(['10:00-12:00'])),
], 'Europe/Madrid');

$schedule->hasSchedule(); // true
$schedule->hoursForDate('2025-01-06')->isClosed(); // true
$instant = new DateTimeImmutable('2025-01-07 08:00 UTC');
$schedule->isOpenAt($instant); // true, las 09:00 en Madrid
$schedule->nextClose($instant); // 7 de enero a las 14:00 en Madrid
$schedule->nextOpen($instant);  // 8 de enero a las 09:00 en Madrid
```

Las fechas `Y-m-d` son locales a la zona IANA del horario (UTC por defecto). Los instantes se convierten a esa zona antes de elegir el día. `hasSchedule()` cuenta las aperturas configuradas en la semana, las excepciones y las temporadas.

## Excepciones de rango

`new ScheduleException('2026-12-24', DaySchedule::closed(), 'Navidad', endDate: '2026-12-31')` sustituye el horario de los ocho días, ambos extremos incluidos. `covers()` recibe una fecha local, `spanDays()` cuenta hasta 366 días e `isRange()` indica si hay más de uno. Un fin igual al inicio equivale a un día suelto. Repetir el mismo intervalo produce `duplicate_date`. Dos intervalos de igual duración con inicios distintos que compartan algún día producen `overlapping_exceptions`.

`$schedule->exceptionFor($date)` devuelve la excepción aplicable o `null`. El índice público `$schedule->exceptions` conserva la más corta por fecha de inicio. Si coinciden varios inicios, guarda la lista original para persistir todas las excepciones.

JSON de `ScheduleException::toArray()` y `fromArray()`. Para un día suelto se puede omitir `end_date` o usar `null`. El motivo también admite `null`.

```json
{"date":"2026-12-24","end_date":"2026-12-31","type":"closed","ranges":[],"reason":"Navidad"}
```

## Temporadas y precedencia

Cada regla sustituye el día completo, incluso si lo deja cerrado. Gana la primera regla aplicable en este orden.

1. Excepción de un día.
2. Excepción de rango más corta.
3. Periodo concreto (`between`).
4. Periodo anual (`yearly`).
5. Semana base.

```php
use LBCDev\ScheduleCore\Schedule;
use LBCDev\ScheduleCore\ValueObjects\DaySchedule;
use LBCDev\ScheduleCore\ValueObjects\Period;
use LBCDev\ScheduleCore\ValueObjects\ScheduleException;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;

$base = new WeeklySchedule([5 => DaySchedule::custom(['09:00-18:00'])]);
$summer = new WeeklySchedule([5 => DaySchedule::custom(['08:00-14:00'])]);
$festival = new WeeklySchedule([5 => DaySchedule::custom(['22:00-02:00'])]);
$seasonal = new Schedule($base, [
    new ScheduleException('2026-07-10', DaySchedule::closed(), 'Obras', endDate: '2026-07-20'),
    new ScheduleException('2026-07-17', DaySchedule::custom(['10:00-12:00']), 'Guardia'),
], 'Europe/Madrid', periods: [
    Period::yearly('Verano', '06-15', '09-15', $summer),
    Period::between('Festival', '2026-07-01', '2026-07-31', $festival),
]);

$result = $seasonal->resolveDate('2026-07-17');
// source = 'exception', name = 'Guardia', schedule = día de 10:00 a 12:00
$friday = $seasonal->hoursForDate('2026-07-24'); // Festival
```

`resolveDate()` devuelve `source` (`exception`, `period` o `weekly`), `name` (motivo, nombre o `null`) y `schedule` (`DaySchedule`). Los periodos incluyen ambos extremos. Dos del mismo tipo que compartan una fecha producen `overlapping_periods`. Un anual puede cruzar diciembre. Se compara el mes y día sin desplazar el 29 de febrero. En años comunes un periodo exclusivo del 29 no se aplica, uno que termina el 29 llega hasta el 28 y uno que empieza el 29 continúa desde el 1 de marzo si incluye ese día.

JSON de `Period::toArray()` y `fromArray()`. Estos ejemplos de entrada usan semanas parciales. La salida incluye los siete días.

```json
{"name":"Festival","type":"between","start":"2026-07-01","end":"2026-07-31","weekly":{"5":{"type":"custom","ranges":[["22:00","02:00"]]}}}
```

```json
{"name":"Invierno","type":"yearly","start":"12-15","end":"01-15","weekly":{"1":{"type":"all_day","ranges":[]}}}
```

## Motor de apertura

`toSpatie()` entrega una instancia independiente. El filtro de `OpeningHours::create()` resuelve el día civil y la cola de la víspera, fusionando aperturas contiguas sin expandir años. Cada consulta de fecha es lineal en excepciones y periodos. En [OpeningHours.php del paquete instalado](vendor/spatie/opening-hours/src/OpeningHours.php), `forDate()` acepta el array devuelto por el filtro y `findNextOpen()` y `findNextClose()` consultan esas fechas. Se configura `setDayLimit(374)` para cubrir un cierre de 366 días y la vuelta a la semana habitual. Si no hay transición en ese horizonte, Spatie puede lanzar `MaximumLimitExceeded`.

## Huecos reservables

```php
use LBCDev\ScheduleCore\Slots\SlotGenerator;

$generator = new SlotGenerator($schedule, durationMinutes: 60, capacity: 3);
$slots = $generator->forDate('2025-01-07'); // cinco huecos
echo $slots[0]->start->format('H:i'); // 09:00
echo $slots[4]->end->format('H:i');   // 14:00
echo $slots[0]->capacity;             // 3
$days = $generator->forRange('2025-01-06', '2025-01-12');

$advance = new SlotGenerator($schedule, 60, minimumNoticeMinutes: 45);
$available = $advance->forDate('2025-01-07', now: new DateTimeImmutable('2025-01-07 09:15 Europe/Madrid'));
```

- `forDate()` y las claves de `forRange()` usan la fecha de inicio de la franja. El viernes de 22:00 a 02:00 genera cuatro huecos de una hora bajo el viernes, incluso los que empiezan el sábado a las 00:00 y 01:00. `Slot::$start` y `Slot::$end` contienen fecha y hora completas en la zona del horario. Un hueco puede atravesar medianoche.
- El paso (`stepMinutes`) vale por defecto la duración. Un paso menor permite ofrecer alternativas solapadas. Cada franja reinicia la cuadrícula y cada hueco debe caber entero en ella.
- Con `bufferMinutes` positivo, el intervalo entre inicios es el mayor entre el paso y la duración más el margen. Se respeta también entre franjas del mismo día. El último hueco puede terminar al cierre.
- La antelación es inclusiva. Con un valor positivo se usa el instante indicado o el reloj del sistema. Con cero se generan también fechas pasadas.
- `forRange()` incluye ambos extremos y devuelve un mapa por fecha con listas vacías para días cerrados. Cada día se calcula por separado.
- La capacidad predeterminada es 1. Representa plazas totales. La aplicación gestiona reservas, ocupación y concurrencia.

## Limitaciones

En cambios de hora se omiten los inicios locales inexistentes y los huecos cuya duración real difiera de la solicitada. Una hora repetida se ofrece como máximo una vez.

## Desarrollo

Tras instalar las dependencias con `composer install`, ejecuta `vendor/bin/phpunit` y `vendor/bin/pint --test`. El proyecto permite PHPUnit 11.5 en PHP 8.2 y PHPUnit 12 en PHP compatible.
