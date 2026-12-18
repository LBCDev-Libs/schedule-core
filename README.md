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

Los objetos son inmutables. `openingRange()` redondea la apertura hacia abajo y el cierre hacia arriba en horas enteras. Devuelve `null` para una semana vacía y `[0, 24]` si hay un día completo. El resumen omite días cerrados y agrupa días consecutivos idénticos. Los idiomas desconocidos usan español.

Cada `TimeRange` incluye el inicio y excluye el final. Acepta minutos desde medianoche o `TimeRange::fromStrings('09:00', '14:00')`. El formato exige dos dígitos por componente y permite `24:00` como cierre. Un día personalizado exige al menos una franja. Se ordenan por inicio y se rechazan solapes. Las contiguas se conservan hasta llamar a `$day->merged()`.

Los errores de horario lanzan `InvalidScheduleException`. Usa `getErrorCode()` para traducirlos y `$error->context` para localizar los datos implicados. Por ejemplo, `overlap` incluye ambas franjas en `context['ranges']`.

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

Las fechas `Y-m-d` son locales a la zona IANA del horario (UTC por defecto). Los instantes se convierten a esa zona antes de elegir el día. Una excepción reemplaza el día entero y se rechazan fechas duplicadas. `hasSchedule()` cuenta también las aperturas excepcionales de una semana vacía.

`spatie/opening-hours` evalúa aperturas y busca las siguientes transiciones. Si se agota su horizonte de búsqueda, puede lanzar `Spatie\OpeningHours\Exceptions\MaximumLimitExceeded`. `toSpatie()` entrega una instancia independiente con franjas contiguas fusionadas. Los motivos de las excepciones quedan en `$schedule->exceptions`, indexados por fecha.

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

- El paso (`stepMinutes`) vale por defecto la duración. Un paso menor permite ofrecer alternativas solapadas. Cada franja reinicia la cuadrícula y cada hueco debe caber entero en ella.
- Con `bufferMinutes` positivo, el intervalo entre inicios es el mayor entre el paso y la duración más el margen. Se respeta también entre franjas del mismo día. El último hueco puede terminar al cierre.
- La antelación es inclusiva. Con un valor positivo se usa el instante indicado o el reloj del sistema. Con cero se generan también fechas pasadas.
- `forRange()` incluye ambos extremos y devuelve un mapa por fecha con listas vacías para días cerrados. Cada día se calcula por separado.
- La capacidad predeterminada es 1. Representa plazas totales. La aplicación gestiona reservas, ocupación y concurrencia.

## Limitaciones

Las franjas nocturnas únicas están pendientes. Para abrir de 22:00 a 02:00, define `22:00-24:00` y `00:00-02:00` en días consecutivos. Las excepciones se aplican por separado y un hueco no puede atravesar esa división. Aunque Spatie admite rangos invertidos, el núcleo los rechaza con `range_order`.

En cambios de hora se omiten los inicios locales inexistentes y los huecos cuya duración real difiera de la solicitada. Una hora repetida se ofrece como máximo una vez.

## Desarrollo

Tras instalar las dependencias con `composer install`, ejecuta `vendor/bin/phpunit` y `vendor/bin/pint --test`. El proyecto permite PHPUnit 11.5 en PHP 8.2 y PHPUnit 12 en PHP compatible.
