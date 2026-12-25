<?php

declare(strict_types=1);

namespace EugeneErg\Uploads;

/** Why something is refused. */
enum Reason
{
    /** There is no such file, it is not his, it was not kept in time, or it is kept already. */
    case Missing;

    /** The piece begins not where the file ends. */
    case WrongOffset;

    case TooLarge;

    /** The owner has too much that nobody has kept yet. */
    case TooMany;

    /** It is not 1 to 100 visible characters of ASCII. */
    case BadName;

    /** Another file of the owner has this name. */
    case NameTaken;
}
