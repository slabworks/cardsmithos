<?php

namespace App\Concerns;

use Illuminate\Database\Eloquent\Builder;

trait HasTeamNumber
{
    public function getRouteKeyName(): string
    {
        return 'team_number';
    }

    protected function numberingTeamId(): int
    {
        return $this->team_id;
    }

    /**
     * @param  Builder<static>  $query
     * @param  array<string, mixed>  $attributes
     */
    protected function insertAndSetId(Builder $query, mixed $attributes): void
    {
        $this->team_id = $this->numberingTeamId();
        $connection = $this->getConnection();
        $connection->transaction(function () use ($connection, $query, $attributes): void {
            $key = ['team_id' => $this->team_id, 'resource' => $this->getTable()];
            $counters = $connection->table('team_resource_counters');
            $counters->upsert(
                [...$key, 'last_number' => 1],
                ['team_id', 'resource'],
                ['last_number' => $connection->raw('team_resource_counters.last_number + 1')],
            );

            $number = $counters->where($key)->lockForUpdate()->soleValue('last_number');
            if (! is_numeric($number)) {
                throw new \UnexpectedValueException('Invalid shop resource counter.');
            }

            $this->team_number = (int) $number;
            parent::insertAndSetId($query, [...$attributes, 'team_id' => $this->team_id, 'team_number' => $this->team_number]);
        }, attempts: 3);
    }
}
