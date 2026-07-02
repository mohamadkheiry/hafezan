<?php

namespace App\Core;

/**
 * Query Builder سبک برای کاهش تکرار SQL در سرویس‌ها.
 * پشتیبانی از where/orderBy/limit/paginate/soft-delete.
 */
class QueryBuilder
{
    private $table;
    private $wheres = [];
    private $params = [];
    private $orderBy = '';
    private $limit = null;
    private $offset = null;
    private $softDeleteColumn = null;
    private $withTrashed = false;
    private $selectCols = '*';

    public function __construct($table, $softDeleteColumn = 'deleted_at')
    {
        $this->table = $table;
        $this->softDeleteColumn = $softDeleteColumn;
    }

    public static function make($table, $softDeleteColumn = 'deleted_at')
    {
        return new self($table, $softDeleteColumn);
    }

    public function select($cols)
    {
        $this->selectCols = $cols;
        return $this;
    }

    public function where($column, $operator, $value = null)
    {
        if ($value === null) {
            $value = $operator;
            $operator = '=';
        }
        $placeholder = 'w' . count($this->params);
        $this->wheres[] = "`$column` $operator :$placeholder";
        $this->params[$placeholder] = $value;
        return $this;
    }

    public function whereIn($column, array $values)
    {
        if (empty($values)) {
            $this->wheres[] = '1=0';
            return $this;
        }
        $placeholders = [];
        foreach ($values as $i => $value) {
            $key = 'wi' . count($this->params) . '_' . $i;
            $placeholders[] = ":$key";
            $this->params[$key] = $value;
        }
        $this->wheres[] = "`$column` IN (" . implode(',', $placeholders) . ')';
        return $this;
    }

    public function whereRaw($sql, array $params = [])
    {
        $this->wheres[] = $sql;
        foreach ($params as $k => $v) {
            $this->params[$k] = $v;
        }
        return $this;
    }

    public function whereLike($column, $term)
    {
        $placeholder = 'l' . count($this->params);
        $this->wheres[] = "`$column` LIKE :$placeholder";
        $this->params[$placeholder] = '%' . $term . '%';
        return $this;
    }

    public function withTrashed()
    {
        $this->withTrashed = true;
        return $this;
    }

    public function orderBy($column, $direction = 'ASC')
    {
        $direction = strtoupper($direction) === 'DESC' ? 'DESC' : 'ASC';
        $this->orderBy = "ORDER BY `$column` $direction";
        return $this;
    }

    public function orderByRaw($sql)
    {
        $this->orderBy = "ORDER BY $sql";
        return $this;
    }

    public function limit($limit, $offset = 0)
    {
        $this->limit = (int) $limit;
        $this->offset = (int) $offset;
        return $this;
    }

    private function buildWhereClause()
    {
        $wheres = $this->wheres;
        if ($this->softDeleteColumn && !$this->withTrashed) {
            $wheres[] = "`{$this->softDeleteColumn}` IS NULL";
        }
        return empty($wheres) ? '' : 'WHERE ' . implode(' AND ', $wheres);
    }

    public function get()
    {
        $sql = "SELECT {$this->selectCols} FROM `{$this->table}` " . $this->buildWhereClause() . ' ' . $this->orderBy;
        if ($this->limit !== null) {
            $sql .= " LIMIT {$this->limit} OFFSET {$this->offset}";
        }
        return Database::fetchAll($sql, $this->params);
    }

    public function first()
    {
        $this->limit(1, 0);
        $rows = $this->get();
        return $rows[0] ?? null;
    }

    public function count()
    {
        $sql = "SELECT COUNT(*) AS c FROM `{$this->table}` " . $this->buildWhereClause();
        $row = Database::fetchOne($sql, $this->params);
        return (int) ($row['c'] ?? 0);
    }

    public function paginate($page = 1, $perPage = 20)
    {
        $page = max(1, (int) $page);
        $perPage = max(1, min(200, (int) $perPage));
        $total = $this->count();
        $this->limit($perPage, ($page - 1) * $perPage);
        $items = $this->get();
        return [
            'items' => $items,
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => (int) ceil($total / $perPage),
            ],
        ];
    }

    public static function insert($table, array $data)
    {
        $cols = array_keys($data);
        $placeholders = array_map(function ($c) { return ':' . $c; }, $cols);
        $sql = "INSERT INTO `$table` (`" . implode('`,`', $cols) . '`) VALUES (' . implode(',', $placeholders) . ')';
        return Database::insertGetId($sql, $data);
    }

    public static function update($table, $id, array $data, $idColumn = 'id')
    {
        $sets = [];
        foreach (array_keys($data) as $col) {
            $sets[] = "`$col` = :$col";
        }
        $sql = "UPDATE `$table` SET " . implode(', ', $sets) . " WHERE `$idColumn` = :__id";
        $data['__id'] = $id;
        return Database::query($sql, $data)->rowCount();
    }

    public static function softDelete($table, $id, $idColumn = 'id')
    {
        return Database::query("UPDATE `$table` SET `deleted_at` = NOW() WHERE `$idColumn` = :id", ['id' => $id]);
    }

    public static function restore($table, $id, $idColumn = 'id')
    {
        return Database::query("UPDATE `$table` SET `deleted_at` = NULL WHERE `$idColumn` = :id", ['id' => $id]);
    }

    public static function find($table, $id, $idColumn = 'id')
    {
        return Database::fetchOne("SELECT * FROM `$table` WHERE `$idColumn` = :id LIMIT 1", ['id' => $id]);
    }
}
