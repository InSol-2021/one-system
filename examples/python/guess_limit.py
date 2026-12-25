"""Stops people from guessing passwords.

Counts wrong passwords for 15 minutes: for each account, and for each address, so that
nobody can try one password on many accounts. The counts are in memory. If your app runs
in several processes (gunicorn with --workers), keep them in your database instead.
"""

import threading
import time

WINDOW_SECONDS = 15 * 60
PER_ACCOUNT = 10
PER_ADDRESS = 100  # All password checks of the CAS server come from one address.

_counts = {}  # key -> [time of the first wrong password, number of wrong passwords]
_lock = threading.Lock()


def _limits(username, address):
    return {
        # Unknown names count too. Otherwise the reply tells who has an account.
        ("account", username.lower()[:100]): PER_ACCOUNT,
        ("address", address): PER_ADDRESS,
    }


def try_count(username, address):
    """Call this before each password check. False: too many wrong passwords, do not check.

    The password counts as wrong until take_back(). Otherwise many requests at the same
    moment would all pass.
    """
    now = time.monotonic()
    limits = _limits(username, address)
    with _lock:
        for key in [k for k, (first, _) in _counts.items() if now - first >= WINDOW_SECONDS]:
            del _counts[key]
        if any(key in _counts and _counts[key][1] >= most for key, most in limits.items()):
            return False
        for key in limits:
            _counts.setdefault(key, [now, 0])[1] += 1
        return True


def take_back(username, address):
    """Call this after a correct password."""
    with _lock:
        for key in _limits(username, address):
            if key in _counts:
                _counts[key][1] -= 1
                if _counts[key][1] == 0:
                    del _counts[key]
