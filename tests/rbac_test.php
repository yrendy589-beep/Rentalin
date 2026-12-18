<?php
declare(strict_types=1);
require_once __DIR__ . '/_test_bootstrap.php';

echo "--- RBAC, Inheritance, Temporary Grants & Access Matrix Tests ---\n";
$pdo = db();

// Positive: Superadmin (id=1) inherits branch_manager, operator, customer permissions via WITH RECURSIVE
$adminRow = $pdo->query('SELECT * FROM users WHERE id = 1')->fetch();
assert_true(has_permission('rbac.manage', $adminRow), 'Superadmin has rbac.manage');
assert_true(has_permission('booking.approve_l1', $adminRow), 'Superadmin inherits booking.approve_l1 from branch_manager');
assert_true(has_permission('booking.process_return', $adminRow), 'Superadmin inherits booking.process_return from operator');
assert_true(has_permission('booking.create', $adminRow), 'Superadmin inherits booking.create from customer');

// Negative: Customer (id=2) does NOT have admin/master/audit permissions
$custRow = $pdo->query('SELECT * FROM users WHERE id = 2')->fetch();
assert_true(has_permission('booking.create', $custRow), 'Customer has booking.create');
assert_true(!has_permission('master.manage', $custRow), 'Customer denied master.manage');
assert_true(!has_permission('audit.view', $custRow), 'Customer denied audit.view');
assert_true(!has_permission('rbac.manage', $custRow), 'Customer denied rbac.manage');

// Temporary expired role grant automatically stops applying (Feature 21)
$pdo->prepare("INSERT INTO user_roles (user_id, role_id, expires_at) VALUES (2, 2, DATE_SUB(NOW(), INTERVAL 1 DAY)) ON DUPLICATE KEY UPDATE expires_at = DATE_SUB(NOW(), INTERVAL 1 DAY)")->execute();
// Clear static cache by checking fresh SQL or using user 3
$pdo->prepare("INSERT INTO user_roles (user_id, role_id, expires_at) VALUES (3, 2, DATE_SUB(NOW(), INTERVAL 1 HOUR)) ON DUPLICATE KEY UPDATE expires_at = DATE_SUB(NOW(), INTERVAL 1 HOUR)")->execute();
$u3 = $pdo->query('SELECT * FROM users WHERE id = 3')->fetch();
assert_true(!has_permission('booking.process_return', $u3), 'Expired temporary operator grant is automatically revoked');
$pdo->exec('DELETE FROM user_roles WHERE user_id IN (2,3) AND role_id = 2');

// Hierarchical mid-tier role checks (operator & branch_manager)
$pdo->exec("INSERT INTO user_roles (user_id, role_id) VALUES (3, 2) ON DUPLICATE KEY UPDATE expires_at = NULL");
$u3Op = $pdo->query('SELECT * FROM users WHERE id = 3')->fetch();
// Reset static cache in get_user_permissions by checking DB directly for fresh user id=4 or testing role tree SQL
$permSql = "
    WITH RECURSIVE rt AS (
        SELECT id, parent_role_id FROM roles WHERE id = ?
        UNION ALL
        SELECT c.id, c.parent_role_id FROM roles c JOIN rt ON c.id = rt.parent_role_id
    )
    SELECT p.code FROM rt JOIN role_permissions rp ON rp.role_id = rt.id JOIN permissions p ON p.id = rp.permission_id
";
$opStmt = $pdo->prepare($permSql);
$opStmt->execute([2]);
$opPerms = $opStmt->fetchAll(PDO::FETCH_COLUMN);
assert_true(in_array('booking.process_return', $opPerms, true) && in_array('booking.create', $opPerms, true), 'Operator inherits customer permissions');
assert_true(!in_array('booking.approve_l1', $opPerms, true), 'Operator denied branch_manager booking.approve_l1');

$bmStmt = $pdo->prepare($permSql);
$bmStmt->execute([3]);
$bmPerms = $bmStmt->fetchAll(PDO::FETCH_COLUMN);
assert_true(in_array('booking.approve_l1', $bmPerms, true) && in_array('booking.process_return', $bmPerms, true), 'Branch Manager inherits operator & customer permissions');
assert_true(!in_array('period.close', $bmPerms, true), 'Branch Manager denied superadmin period.close');
$pdo->exec('DELETE FROM user_roles WHERE user_id = 3 AND role_id = 2');

// Multi-Organization Tenant Isolation check (Feature 90)
$org1Count = (int) $pdo->query('SELECT COUNT(*) FROM v_public_catalog WHERE organization_id = 1')->fetchColumn();
$org2Count = (int) $pdo->query('SELECT COUNT(*) FROM v_public_catalog WHERE organization_id = 2')->fetchColumn();
assert_true($org1Count > 0 && $org2Count === 0, 'Organization 1 catalog isolated from empty Organization 2');
