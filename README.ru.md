# rasuvaeff/outbox-testing

[![Stable Version](https://poser.pugx.org/rasuvaeff/outbox-testing/v/stable)](https://packagist.org/packages/rasuvaeff/outbox-testing)
[![Total Downloads](https://poser.pugx.org/rasuvaeff/outbox-testing/downloads)](https://packagist.org/packages/rasuvaeff/outbox-testing)
[![Build](https://github.com/rasuvaeff/outbox-testing/actions/workflows/build.yml/badge.svg)](https://github.com/rasuvaeff/outbox-testing/actions)
[![Static analysis](https://github.com/rasuvaeff/outbox-testing/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/rasuvaeff/outbox-testing/actions)
[![Psalm Level](https://shepherd.dev/github/rasuvaeff/outbox-testing/level.svg)](https://shepherd.dev/github/rasuvaeff/outbox-testing)
[![License](https://poser.pugx.org/rasuvaeff/outbox-testing/license)](https://packagist.org/packages/rasuvaeff/outbox-testing)

[English version](README.md)

Контрактные проверки для хранилищ [`rasuvaeff/outbox`](https://github.com/rasuvaeff/outbox):
43 именованных сценария, которые показывают, делает ли ваша реализация
`StorageInterface` или `ManageableStorageInterface` то, на что рассчитывает
ядро. Тестовый фреймворк не требуется.

> Пользуетесь AI-ассистентом? В [llms.txt](llms.txt) лежит компактный справочник по API.

## Требования

- PHP 8.3+
- `rasuvaeff/outbox` ^1.0
- `psr/clock` ^1.0

## Установка

```bash
composer require --dev rasuvaeff/outbox-testing
```

## Использование

Сценарий получает фабрику **пустого** хранилища и бросает
`ContractViolationException`, если хранилище отвечает не так, как требует
контракт. Сценарии подключаются через провайдер данных.

Testo:

```php
use Psr\Clock\ClockInterface;
use Rasuvaeff\OutboxTesting\ManageableStorageScenario;
use Rasuvaeff\OutboxTesting\StorageContract;
use Rasuvaeff\OutboxTesting\StorageScenario;
use Testo\Assert\ExpectNoAssertions;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
final class MyStorageContractTest
{
    #[ExpectNoAssertions]
    #[DataProvider('scenarios')]
    public function meetsTheContract(StorageScenario|ManageableStorageScenario $scenario): void
    {
        $scenario->run(fn (ClockInterface $clock): MyStorage => new MyStorage($this->emptyDatabase(), $clock));
    }

    public static function scenarios(): iterable
    {
        foreach ([...StorageContract::scenarios(), ...StorageContract::manageableScenarios()] as $name => $scenario) {
            yield $name => [$scenario];
        }
    }
}
```

PHPUnit:

```php
#[DataProvider('scenarios')]
#[DoesNotPerformAssertions]
public function testMeetsTheContract(StorageScenario|ManageableStorageScenario $scenario): void
{
    $scenario->run(fn (ClockInterface $clock): MyStorage => new MyStorage($this->emptyDatabase(), $clock));
}
```

Нарушение называет шаг, ожидаемое значение и ответ хранилища:

```text
release() under a lost claim: expected false, got true
```

### Что обязана делать фабрика

| Требование | Зачем |
|---|---|
| Возвращать хранилище без сообщений | каждый сценарий начинает с пустого хранилища; очищайте таблицу или создавайте новую базу в фабрике |
| Передать часы хранилищу, если оно их принимает | часы намеренно неверны — на недели вперёд. Возраст захвата считается от момента, переданного в `claimReady()`; хранилище, которое ставит время захвата по своим часам, провалит сценарии про устаревшие захваты. Хранилище без часов аргумент игнорирует |
| Собирать хранилище так же, как в production | сценарии проходят при любой политике для подтверждённого сообщения (остаётся `Published` или удаляется); запускайте их по разу на каждую конфигурацию, которую выпускаете |

### API

| Элемент | Назначение |
|---|---|
| `StorageContract::scenarios()` | 32 проверки `StorageInterface`, `array<имя, StorageScenario>` |
| `StorageContract::manageableScenarios()` | 11 проверок `ManageableStorageInterface`, `array<имя, ManageableStorageScenario>` |
| `StorageScenario::$name`, `ManageableStorageScenario::$name` | имя сценария, совпадает с ключом массива |
| `StorageScenario::run(Closure $factory)` | `Closure(ClockInterface): StorageInterface` |
| `ManageableStorageScenario::run(Closure $factory)` | `Closure(ClockInterface): ManageableStorageInterface` |
| `ContractViolationException` | что бросает непройденная проверка |

### Что проверяется

| Группа | Сценарии |
|---|---|
| Запись | чтение без изменений; идентификаторы, отличающиеся только регистром, это разные сообщения; замена по тому же id; повторно записанное опубликованное сообщение снова ожидает; запись сбрасывает захват; payload больше 64 КБ сохраняется; `saveBatch()` |
| Списки | порядок, фильтр по типу и лимит у `findPending()`, и то, что он ничего не захватывает |
| Захват | приоритет, затем возраст; лимит; фильтр по типу, точный до регистра; захваченное сообщение в `Processing` и не захватывается дважды; у каждого захвата свой токен; граница паузы; сообщение без попыток выдаётся |
| Исходы | `release()`, `markFailed()`, `markPublished()`, `markPublishedBatch()` сохраняют попытки переданной копии; `markFailed()` без захвата; исход трогает только своё сообщение; запись воркера не создаёт сообщение |
| Потерянный захват | `release()` и `markFailed()` с потерянным захватом ничего не меняют; `markPublished()` всё равно проходит; опубликованное сообщение остаётся опубликованным |
| Оператор | `stats()`; `findFailed()`; `requeue()`; устаревшие захваты находятся и освобождаются без траты попытки; воркер, чей захват освободили, получает отказ; `deleteByStatus()`; `deleteByAggregate()`, точный до регистра для агрегатов и типов; сообщение, стёртое во время доставки, не возвращается |

### Что не проверяется

- Два процесса, захватывающие одновременно, блокировки и `SKIP LOCKED`.
- Транзакция, в которой приложение записывает сообщение.
- Отказ `saveBatch()` на id, который уже есть в хранилище: эту ошибку ядро
  оставляет за backend-ом.

Это остаётся в интеграционных тестах самого backend-а.

## Безопасность

Сценарии свободно пишут и удаляют. Запускайте их на тестовой базе или на
хранилище в памяти, но не на таблице с настоящими сообщениями.

## Примеры

Исполняемые скрипты лежат в [`examples/`](examples/).

## Разработка

```bash
make build        # full gate: validate + normalize + require-checker + cs + psalm + test
make cs-fix
make psalm
make test
make mutation
```

## Лицензия

BSD-3-Clause. См. [LICENSE.md](LICENSE.md).
