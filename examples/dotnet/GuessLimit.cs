namespace CasDemo;

/// <summary>
/// Stops people from guessing passwords.
///
/// Counts wrong passwords for 15 minutes: for each account, and for each address, so that
/// nobody can try one password on many accounts. The counts are in memory. If your app runs
/// in several processes, keep them in your database instead.
/// </summary>
public sealed class GuessLimit
{
    private const long WindowMs = 15 * 60 * 1000;
    private const int PerAccount = 10;
    private const int PerAddress = 100; // All password checks of the CAS server come from one address.

    private readonly Dictionary<string, (long FirstAt, int Wrong)> _counts = new();

    /// <summary>
    /// Call this before each password check. False: too many wrong passwords, do not check.
    /// The password counts as wrong until <see cref="TakeBack"/>. Otherwise many requests at
    /// the same moment would all pass.
    /// </summary>
    public bool TryCount(string username, string address)
    {
        var now = Environment.TickCount64;
        var limits = Limits(username, address);
        lock (_counts)
        {
            foreach (var (key, count) in _counts)
                if (now - count.FirstAt >= WindowMs) _counts.Remove(key);

            foreach (var (key, most) in limits)
                if (_counts.TryGetValue(key, out var count) && count.Wrong >= most) return false;

            foreach (var (key, _) in limits)
            {
                var (firstAt, wrong) = _counts.GetValueOrDefault(key, (now, 0));
                _counts[key] = (firstAt, wrong + 1);
            }
            return true;
        }
    }

    /// <summary>Call this after a correct password.</summary>
    public void TakeBack(string username, string address)
    {
        lock (_counts)
        {
            foreach (var (key, _) in Limits(username, address))
            {
                if (!_counts.TryGetValue(key, out var count)) continue;
                if (count.Wrong > 1) _counts[key] = (count.FirstAt, count.Wrong - 1);
                else _counts.Remove(key);
            }
        }
    }

    private static (string Key, int Most)[] Limits(string username, string address)
    {
        var name = username.ToLowerInvariant();
        return
        [
            // Unknown names count too. Otherwise the reply tells who has an account.
            ($"account {name[..Math.Min(100, name.Length)]}", PerAccount),
            ($"address {address}", PerAddress),
        ];
    }
}
