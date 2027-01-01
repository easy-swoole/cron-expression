<?php

namespace EasySwoole\CronExpression;

interface FieldFactoryInterface
{
    public function getField(int $position): FieldInterface;
}
