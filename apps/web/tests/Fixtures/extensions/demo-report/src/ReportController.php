<?php

namespace Extensions\DemoReport;

class ReportController
{
    public function __invoke(): string
    {
        return 'A report of this customer';
    }
}
