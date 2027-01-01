# EasySwoole CronExpression

用于 PHP 8.2 及以上的 PHP 8.x 项目。可校验 Cron 表达式、判断当前分钟是否命中，并向前或向后查询执行时间。运行时不依赖 Swoole。

本项目从 [dragonmantank/cron-expression v3.6.1](https://github.com/dragonmantank/cron-expression/tree/v3.6.1) 独立维护。EasySwoole 版本采用 [Apache License 2.0](LICENSE)。上游代码保留[原作者的版权声明和 MIT 许可](LICENSE-MIT)，分发时请同时附带这两个文件。

## 为什么 fork

EasySwoole Crontab 用 `isDue()` 判断当前分钟是否应投递任务，用 `getNextRunDate()` 试算并展示下次执行时间。上游 v3.6.1 在部分规则下会漏判，两种查询的结果也可能不一致。例如，`*/15,5 * * * *` 在 00:05 能命中，但从 00:04 查询下次执行时间却得到 00:15。为了让调度和查询结果一致，我们在解析库中统一修复规则校验、匹配和时间推算。

以下结果使用 UTC 时间对照上游 v3.6.1 和本项目。查询下次执行时间时默认排除起点。

| 规则 | 查询场景 | 上游 v3.6.1 | 本项目 |
| --- | --- | --- | --- |
| `0 9 * * MON-FRI/2` | 2027-01-04（周一）09:00 是否命中 | 否 | 是，每周一、三、五命中 |
| `*/15,5 * * * *` | 从 00:00 查询上次和下次 | 前一天 23:05、当天 00:15 | 前一天 23:45、当天 00:05 |
| `*/59 * * * *` | 从 00:59 查询下次 | 01:59 | 01:00，保留每小时第 0 分钟 |
| `0 0 1 * MON` | 从 2027-01-31 零点调用 `getNextRunDate($start, 1)`，查询第 2 次命中 | 2 月 1 日，当天恰逢周一，重复计数 | 2 月 8 日，2 月 1 日只计一次 |
| `0 0 31W * *` | 从 2027-02-01 零点查询下次 | 2 月 3 日 | 3 月 31 日，跳过没有 31 日的月份 |
| `0 0 LW * *` | 从 2027-02-01 零点查询下次 | 3 月 1 日 | 2 月 26 日，当月最后一个工作日（周一至周五） |

规则校验也更严格。上游的 `isValidExpression()` 会接受 `*/-5 * * * *`、`10-3 * * * *` 和 `0 0 * * MON#1#extra`。本项目拒绝这些规则，且 `setExpression()` 校验失败时保留原规则。其他修复及来源见 [CHANGELOG](CHANGELOG.md)。

`easyswoole/cron-expression` 与上游包可以共存。调用方需要显式依赖本包，并将 `use Cron\CronExpression;` 改为 `use EasySwoole\CronExpression\CronExpression;`。仅安装本包不会改变仍使用上游命名空间的代码。

## 本地使用

在仓库根目录运行 `composer install`。将下面的代码保存在同一目录下即可运行。

```php
<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use EasySwoole\CronExpression\CronExpression;

$cron = new CronExpression('*/15,5 * * * *');
$now = new DateTimeImmutable('2027-01-01 00:00:00', new DateTimeZone('Asia/Shanghai'));

var_dump($cron->isDue($now));                            // true
echo $cron->getNextRunDate($now)->format('H:i'), "\n";     // 00:05
echo $cron->getPreviousRunDate($now)->format('H:i'), "\n"; // 23:45
foreach ($cron->getMultipleRunDates(3, $now) as $date) {
    echo $date->format('H:i'), "\n"; // 00:05、00:15、00:30
}
```

在另一个项目中试用未发布的代码时，可在该项目的 `composer.json` 中添加本地 path 仓库。下面假设两个仓库位于同一个父目录，且使用 main 分支。

```json
{
    "repositories": [
        { "type": "path", "url": "../cron-expression" }
    ],
    "require": {
        "easyswoole/cron-expression": "dev-main"
    }
}
```

## 规则

五段表达式依次为分钟、小时、日期、月份和星期。支持列表、范围和正整数步长，例如 `0,30 9-17 * JAN-MAR MON-FRI`。星期日可写成 0、7 或 SUN。英文缩写不区分大小写。

| 表达式 | 执行时间 |
| --- | --- |
| `*/59 * * * *` | 每小时第 0 和第 59 分钟 |
| `0 9 * * MON-FRI/2` | 周一、三、五的 09:00 |
| `0 0 1 * MON` | 每月 1 日或每周一的零点，重合时只算一次 |
| `0 18 LW * *` | 每月最后一个周一至周五中的一天，18:00 |
| `0 9 * * MON#2` | 每月第二个周一的 09:00 |

保留上游的别名和扩展语法，包括 `@daily`、`@hourly`、`?`、`L`、`W` 和 `#`。调用方可以另行限制允许的语法。

日期和星期沿用上游语义。单独的 `*` 或 `?` 表示该字段不限制日期。其余情况下两个字段取并集。例如 `0 0 */2 * MON` 在每月奇数日或每周一执行，这与 Cronie 对星号步长的处理有差异。时区及夏令时处理也沿用上游行为。

## 校验和时间查询

- `CronExpression::isValidExpression($rule)` 只检查语法。构造和修改时遇到非法字段会抛出 `InvalidArgumentException`。修改失败后旧规则保持有效。
- 语法通过的规则也可能没有可用日期，例如 `0 0 31 2 *`。需要验证可执行性时，调用 `getNextRunDate()` 并处理达到搜索上限时的 `RuntimeException`。
- `isDue()` 按分钟判断，忽略秒。前后时间查询默认排除当前分钟，第三个参数传入 `true` 可将其包含在内。第二个参数为跳过的命中次数，从 0 开始。
- 建议传入带时区的 `DateTimeImmutable`。查询返回 `DateTime` 对象。

## 测试

```bash
composer install
composer test
composer phpstan
```
