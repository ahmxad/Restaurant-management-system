<?php

namespace App\Enums;

enum ReportKind: string
{
    case Sales = 'sales';
    case Products = 'products';
    case Categories = 'categories';
    case Payments = 'payments';
    case Deliveries = 'deliveries';
    case Inventory = 'inventory';
    case Purchases = 'purchases';
    case Expenses = 'expenses';
    case Customers = 'customers';
}
