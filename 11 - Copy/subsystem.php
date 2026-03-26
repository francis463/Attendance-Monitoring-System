<?php
require_once 'config.php';
require_admin();

$entity = $_GET['entity'] ?? '';
if (!isset($SUBSYSTEMS[$entity])) {
    header('Location: dashboard.php');
    exit;
}

$sub = $SUBSYSTEMS[$entity];
$table = $sub['table'];

$action = $_GET['action'] ?? 'list';
if (!in_array($action, ['list', 'add', 'edit', 'delete'], true)) {
    $action = 'list';
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$messages = [
    'added' => 'Record added successfully.',
    'updated' => 'Record updated successfully.',
    'deleted' => 'Record deleted successfully.',
    'missing' => 'Record not found.'
];
$message = '';
if (isset($_GET['msg']) && isset($messages[$_GET['msg']])) {
    $message = $messages[$_GET['msg']];
}

$errors = [];
$record = null;

function format_cell($value, $name = '') {
    if ($value === null) {
        return '';
    }
    $text = (string)$value;
    if ($name === 'scheduled_at' || $name === 'created_at') {
        $text = substr($text, 0, 19);
    }
    if (strlen($text) > 60) {
        $text = substr($text, 0, 57) . '...';
    }
    return e($text);
}

if ($action === 'delete' && $id > 0) {
    db_execute($mysqli, "DELETE FROM `$table` WHERE id = ?", 'i', [$id]);
    header('Location: subsystem.php?entity=' . urlencode($entity) . '&msg=deleted');
    exit;
}

if ($action === 'edit') {
    if ($id <= 0) {
        header('Location: subsystem.php?entity=' . urlencode($entity));
        exit;
    }
    $record = db_fetch_one($mysqli, "SELECT * FROM `$table` WHERE id = ? LIMIT 1", 'i', [$id]);
    if (!$record) {
        header('Location: subsystem.php?entity=' . urlencode($entity) . '&msg=missing');
        exit;
    }
}

if ($action === 'add' || $action === 'edit') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $columns = [];
        $types = '';
        $params = [];

        foreach ($sub['form_fields'] as $field) {
            $name = $field['name'];
            $dbName = $field['db'] ?? $name;
            $type = $field['type'];
            $value = isset($_POST[$name]) ? trim((string)$_POST[$name]) : '';
            $required = $action === 'add'
                ? ($field['required_on_add'] ?? true)
                : ($field['required_on_edit'] ?? true);

            if ($type === 'password') {
                if ($value === '') {
                    if ($required) {
                        $errors[] = $field['label'] . ' is required.';
                    }
                    continue;
                }
                $value = password_hash($value, PASSWORD_DEFAULT);
            } else {
                if ($type === 'email' && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = $field['label'] . ' must be a valid email.';
                    continue;
                }
                if ($type === 'number' && $value !== '' && !is_numeric($value)) {
                    $errors[] = $field['label'] . ' must be numeric.';
                    continue;
                }
                if (!empty($field['options']) && $value !== '' && !in_array($value, $field['options'], true)) {
                    $errors[] = $field['label'] . ' has an invalid selection.';
                    continue;
                }
                if ($type === 'datetime-local' && $value !== '') {
                    $value = str_replace('T', ' ', $value);
                    if (strlen($value) === 16) {
                        $value .= ':00';
                    }
                }
            }

            if ($value === '') {
                if ($required) {
                    $errors[] = $field['label'] . ' is required.';
                }
                continue;
            }

            $columns[] = $dbName;
            $params[] = $value;

            if (isset($field['bind'])) {
                $types .= $field['bind'];
            } else {
                $types .= ($type === 'number') ? 'i' : 's';
            }
        }

        if (empty($errors)) {
            if ($action === 'add') {
                $colSql = implode(', ', array_map(function ($c) { return "`$c`"; }, $columns));
                $ph = implode(', ', array_fill(0, count($columns), '?'));
                $sql = "INSERT INTO `$table` ($colSql) VALUES ($ph)";
                db_execute($mysqli, $sql, $types, $params);
                header('Location: subsystem.php?entity=' . urlencode($entity) . '&msg=added');
                exit;
            }

            if ($action === 'edit') {
                if (count($columns) === 0) {
                    $errors[] = 'No changes submitted.';
                } else {
                    $setSql = implode(', ', array_map(function ($c) { return "`$c` = ?"; }, $columns));
                    $sql = "UPDATE `$table` SET $setSql WHERE id = ?";
                    $types .= 'i';
                    $params[] = $id;
                    db_execute($mysqli, $sql, $types, $params);
                    header('Location: subsystem.php?entity=' . urlencode($entity) . '&msg=updated');
                    exit;
                }
            }
        }
    }
}

$rows = [];
if ($action === 'list') {
    $columns = array_map(function ($field) { return $field['name']; }, $sub['list_fields']);
    $selectCols = implode(', ', array_map(function ($c) { return "`$c`"; }, $columns));
    $rows = db_fetch_all($mysqli, "SELECT $selectCols FROM `$table` ORDER BY id DESC");
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title><?php echo e($sub['label']); ?></title>
  <link rel="stylesheet" href="assets/style.css">
  <link rel="stylesheet" href="assets/nav.css">
  <?php if (!empty($sub['css'])) : ?>
  <link rel="stylesheet" href="<?php echo e($sub['css']); ?>">
  <?php endif; ?>
</head>
<body>
  <div class="app">
    <?php render_sidebar($entity); ?>
    <main class="main">
      <?php render_topbar($sub['label']); ?>

      <?php if ($message) : ?>
        <div class="notice"><?php echo e($message); ?></div>
      <?php endif; ?>

      <?php if (!empty($errors)) : ?>
        <div class="error">
          <?php foreach ($errors as $error) : ?>
            <div><?php echo e($error); ?></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if ($action === 'list') : ?>
        <div class="list-header">
          <div class="section-title">Records</div>
          <a class="btn" href="subsystem.php?entity=<?php echo e($entity); ?>&action=add">Add New</a>
        </div>
        <table class="table">
          <thead>
            <tr>
              <?php foreach ($sub['list_fields'] as $field) : ?>
                <th><?php echo e($field['label']); ?></th>
              <?php endforeach; ?>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($rows)) : ?>
              <tr>
                <td colspan="<?php echo count($sub['list_fields']) + 1; ?>">No records found.</td>
              </tr>
            <?php else : ?>
              <?php foreach ($rows as $row) : ?>
                <tr>
                  <?php foreach ($sub['list_fields'] as $field) : ?>
                    <?php $name = $field['name']; ?>
                    <td><?php echo format_cell($row[$name] ?? '', $name); ?></td>
                  <?php endforeach; ?>
                  <td>
                    <div class="actions">
                      <a class="btn btn-secondary btn-small" href="subsystem.php?entity=<?php echo e($entity); ?>&action=edit&id=<?php echo (int)$row['id']; ?>">Edit</a>
                      <a class="btn btn-danger btn-small" href="subsystem.php?entity=<?php echo e($entity); ?>&action=delete&id=<?php echo (int)$row['id']; ?>" onclick="return confirm('Delete this record?');">Delete</a>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      <?php else : ?>
        <div class="list-header">
          <div class="section-title"><?php echo $action === 'add' ? 'Add Record' : 'Edit Record'; ?></div>
          <a class="btn btn-secondary" href="subsystem.php?entity=<?php echo e($entity); ?>">Back to List</a>
        </div>
        <form method="post" class="form">
          <?php foreach ($sub['form_fields'] as $field) : ?>
            <?php
              $name = $field['name'];
              $type = $field['type'];
              $required = $action === 'add' ? ($field['required_on_add'] ?? true) : ($field['required_on_edit'] ?? true);
              $value = '';
              if ($type !== 'password') {
                  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                      $value = $_POST[$name] ?? '';
                  } elseif ($record) {
                      $dbName = $field['db'] ?? $name;
                      $value = $record[$dbName] ?? '';
                  }
                  if ($type === 'datetime-local' && $value !== '') {
                      $value = str_replace(' ', 'T', substr($value, 0, 16));
                  }
              }
            ?>
            <div class="form-row">
              <label for="<?php echo e($name); ?>"><?php echo e($field['label']); ?><?php echo $required ? ' *' : ''; ?></label>
              <?php if (!empty($field['options'])) : ?>
                <select id="<?php echo e($name); ?>" name="<?php echo e($name); ?>" <?php echo $required ? 'required' : ''; ?>>
                  <option value="">Select <?php echo e($field['label']); ?></option>
                  <?php foreach ($field['options'] as $option) : ?>
                    <?php $selected = ($option === $value) ? 'selected' : ''; ?>
                    <option value="<?php echo e($option); ?>" <?php echo $selected; ?>><?php echo e($option); ?></option>
                  <?php endforeach; ?>
                </select>
              <?php elseif ($type === 'textarea') : ?>
                <textarea id="<?php echo e($name); ?>" name="<?php echo e($name); ?>" <?php echo $required ? 'required' : ''; ?>><?php echo e($value); ?></textarea>
              <?php else : ?>
                <input id="<?php echo e($name); ?>" name="<?php echo e($name); ?>" type="<?php echo e($type); ?>" <?php echo $required ? 'required' : ''; ?> value="<?php echo e($value); ?>">
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
          <div class="form-actions">
            <button class="btn" type="submit"><?php echo $action === 'add' ? 'Create' : 'Save Changes'; ?></button>
            <a class="btn btn-secondary" href="subsystem.php?entity=<?php echo e($entity); ?>">Cancel</a>
          </div>
        </form>
      <?php endif; ?>
    </main>
  </div>
</body>
</html>

