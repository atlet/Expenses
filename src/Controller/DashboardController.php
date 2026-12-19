<?php

declare(strict_types=1);

namespace App\Controller;

class DashboardController extends AppController {
    public function index() {
        $today = (new \App\Service\RecurringExpenseGenerator())->today();
        $this->set('forecast', (new \App\Service\Forecast())->overview($today, $today));
        $peopleTable = $this->fetchTable('People');
        $balances = $peopleTable->getBalances();

        $suggestedSettlements = $peopleTable->getSuggestedSettlements();        

        $this->set(compact('balances', 'suggestedSettlements'));
    }
}
