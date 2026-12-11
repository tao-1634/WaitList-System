<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * 業務ルールに反する操作をしたときに投げる例外。
 * メッセージはそのまま画面に出すので、利用者に見せてよい日本語だけを入れる。
 */
class TicketException extends RuntimeException {}
