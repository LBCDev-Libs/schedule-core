# Registro de cambios

Este registro sigue [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/).

## [0.2.0] - Sin publicar

### Añadido

- Franjas nocturnas y huecos del día de inicio, con validación de solapes entre días.
- Excepciones inclusivas de hasta 366 días, temporadas concretas y anuales, JSON, `exceptionFor()` y `resolveDate()`.
- Resolución por fecha mediante un filtro de Spatie, con horizonte de búsqueda de 374 días.

### Cambios incompatibles

- Un cierre anterior al inicio pasa a indicar una noche. `endMinute` puede superar 1440 y `openingRange()` puede superar 24 horas. Iniciar a las 24:00 produce `invalid_time`.
- Se admiten excepciones de distinta duración con el mismo inicio. El índice público muestra la más corta.
- `toSpatie()->exceptions()` queda vacío al usar filtros. Consulta `exceptionFor()` para conocer la excepción efectiva.

## [0.1.0] - Sin publicar

### Añadido

- Horarios semanales inmutables, tipos de día, validación de solapes y resumen en español e inglés.
- Excepciones por fecha, zonas horarias y consultas de apertura con Spatie.
- Generación de huecos por día o intervalo con capacidad, paso, antelación y margen.
- Pruebas unitarias y comprobaciones de integración continua con PHPUnit y Pint.
