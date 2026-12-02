<?php

namespace EduFlexit\ContentConnector\Contracts;

use EduFlexit\ContentConnector\Xapi\Statement;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Where the host application keeps xAPI statements captured from embedded content.
 */
interface StatementStore
{
    /**
     * Persist one statement.
     *
     * Both the statement and the context come from the browser. The actor in the
     * statement is whatever the embedded content reported, so identify the learner
     * by $user, and check that $user may write to the records the context points
     * at (for example a resource or a session id) before linking the statement to them.
     *
     * @param  array<string|int, string|int|float|bool|null>  $context  Values the host page set on the iframe. Numeric keys such as "2026" arrive as integers.
     * @return string|int|null An identifier of the stored statement, returned to the browser.
     */
    public function store(Statement $statement, ?Authenticatable $user, array $context): string|int|null;
}
