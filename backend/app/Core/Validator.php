<?php

namespace App\Core;

/**
 * اعتبارسنجی ساده مبتنی بر قوانین رشته‌ای، مثل: 'required|max:100|unique:users,username'
 */
class Validator
{
    private $data;
    private $rules;
    private $errors = [];
    private $labels;

    public function __construct(array $data, array $rules, array $labels = [])
    {
        $this->data = $data;
        $this->rules = $rules;
        $this->labels = $labels;
    }

    public static function make(array $data, array $rules, array $labels = [])
    {
        return new self($data, $rules, $labels);
    }

    public function fails()
    {
        $this->errors = [];
        foreach ($this->rules as $field => $ruleString) {
            $fieldRules = explode('|', $ruleString);
            $ruleNames = array_map(function ($r) { return explode(':', $r, 2)[0]; }, $fieldRules);
            $isNumericField = in_array('numeric', $ruleNames, true) || in_array('integer', $ruleNames, true);
            $value = $this->data[$field] ?? null;
            $label = $this->labels[$field] ?? $field;

            foreach ($fieldRules as $rule) {
                $params = [];
                if (strpos($rule, ':') !== false) {
                    [$rule, $paramStr] = explode(':', $rule, 2);
                    // «regex» یک الگوی واحد است و ممکن است کاما داشته باشد (مثل {4,30})؛
                    // برخلاف سایر قوانین (unique/in/...) که پارامترهای چندگانه با کاما جدا می‌شوند.
                    $params = ($rule === 'regex') ? [$paramStr] : explode(',', $paramStr);
                }
                $this->applyRule($field, $label, $value, $rule, $params, $isNumericField);
            }
        }
        return !empty($this->errors);
    }

    public function errors()
    {
        return $this->errors;
    }

    private function addError($field, $message)
    {
        $this->errors[$field][] = $message;
    }

    private function applyRule($field, $label, $value, $rule, array $params, $isNumericField = false)
    {
        $isEmpty = $value === null || $value === '';

        switch ($rule) {
            case 'required':
                if ($isEmpty) {
                    $this->addError($field, "$label الزامی است.");
                }
                break;
            case 'nullable':
                break;
            case 'string':
                if (!$isEmpty && !is_string($value)) {
                    $this->addError($field, "$label باید متنی باشد.");
                }
                break;
            case 'numeric':
                if (!$isEmpty && !is_numeric($value)) {
                    $this->addError($field, "$label باید عددی باشد.");
                }
                break;
            case 'integer':
                if (!$isEmpty && filter_var($value, FILTER_VALIDATE_INT) === false) {
                    $this->addError($field, "$label باید عدد صحیح باشد.");
                }
                break;
            case 'email':
                if (!$isEmpty && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $this->addError($field, "$label معتبر نیست.");
                }
                break;
            case 'min':
                if (!$isEmpty) {
                    $min = (float) $params[0];
                    $len = $isNumericField ? (float) $value : mb_strlen((string) $value);
                    if ($len < $min) {
                        $message = $isNumericField ? "$label باید حداقل $min باشد." : "$label باید حداقل $min کاراکتر باشد.";
                        $this->addError($field, $message);
                    }
                }
                break;
            case 'max':
                if (!$isEmpty) {
                    $max = (float) $params[0];
                    $len = $isNumericField ? (float) $value : mb_strlen((string) $value);
                    if ($len > $max) {
                        $message = $isNumericField ? "$label باید حداکثر $max باشد." : "$label باید حداکثر $max کاراکتر باشد.";
                        $this->addError($field, $message);
                    }
                }
                break;
            case 'in':
                if (!$isEmpty && !in_array((string) $value, $params, true)) {
                    $this->addError($field, "$label نامعتبر است.");
                }
                break;
            case 'regex':
                if (!$isEmpty && !preg_match($params[0], $value)) {
                    $this->addError($field, "$label فرمت صحیحی ندارد.");
                }
                break;
            case 'confirmed':
                $confirmField = $field . '_confirmation';
                if (($this->data[$confirmField] ?? null) !== $value) {
                    $this->addError($field, "$label و تکرار آن مطابقت ندارند.");
                }
                break;
            case 'unique':
                if (!$isEmpty) {
                    $table = Database::table($params[0]);
                    $column = $params[1] ?? $field;
                    $ignoreId = $params[2] ?? null;
                    $sql = "SELECT COUNT(*) AS c FROM `$table` WHERE `$column` = :v";
                    $bind = ['v' => $value];
                    if ($ignoreId) {
                        $sql .= ' AND id != :ignore';
                        $bind['ignore'] = $ignoreId;
                    }
                    if (Database::isBooted()) {
                        $row = Database::fetchOne($sql, $bind);
                        if (((int) ($row['c'] ?? 0)) > 0) {
                            $this->addError($field, "$label قبلا استفاده شده است.");
                        }
                    }
                }
                break;
            case 'exists':
                if (!$isEmpty) {
                    $table = Database::table($params[0]);
                    $column = $params[1] ?? 'id';
                    $row = Database::fetchOne("SELECT COUNT(*) AS c FROM `$table` WHERE `$column` = :v", ['v' => $value]);
                    if (((int) ($row['c'] ?? 0)) === 0) {
                        $this->addError($field, "$label یافت نشد.");
                    }
                }
                break;
            case 'date':
                if (!$isEmpty && !strtotime($value)) {
                    $this->addError($field, "$label تاریخ معتبری نیست.");
                }
                break;
        }
    }
}
