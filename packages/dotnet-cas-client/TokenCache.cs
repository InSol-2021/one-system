using System.Diagnostics;
using System.Security.Cryptography;
using System.Text;

namespace CasSystem.Client;

/// <summary>Users of recently validated tokens, keyed by SHA-256 of the token.</summary>
/// <remarks>
/// Only used when <see cref="CasConfig.TokenCacheTtlSeconds"/> is set. Every entry lives
/// equally long, so the oldest entry is always the next to expire.
/// </remarks>
internal sealed class TokenCache
{
    private const int DefaultMaxEntries = 10_000;

    private readonly object _lock = new();
    private readonly LinkedList<Entry> _oldestFirst = new();
    private readonly Dictionary<string, LinkedListNode<Entry>> _byKey = new();
    private readonly TimeSpan _ttl;
    private readonly int _maxEntries;
    private readonly Func<TimeSpan> _clock;

    public TokenCache(int ttlSeconds) : this(ttlSeconds, DefaultMaxEntries, MonotonicClock())
    {
    }

    public TokenCache(int ttlSeconds, int maxEntries, Func<TimeSpan> clock)
    {
        _ttl = TimeSpan.FromSeconds(ttlSeconds);
        _maxEntries = maxEntries;
        _clock = clock;
    }

    public void Put(string token, Dictionary<string, object> user)
    {
        if (_ttl <= TimeSpan.Zero) return;
        var key = KeyOf(token);
        lock (_lock)
        {
            Purge();
            Remove(key);
            if (_byKey.Count >= _maxEntries) Remove(_oldestFirst.First!.Value.Key);
            _byKey[key] = _oldestFirst.AddLast(new Entry(key, new(user), _clock() + _ttl));
        }
    }

    public Dictionary<string, object>? Get(string token)
    {
        var key = KeyOf(token);
        lock (_lock)
        {
            Purge();
            return _byKey.TryGetValue(key, out var node) ? new(node.Value.User) : null;
        }
    }

    public void Evict(string token)
    {
        var key = KeyOf(token);
        lock (_lock)
        {
            Purge();
            Remove(key);
        }
    }

    private void Purge()
    {
        var now = _clock();
        while (_oldestFirst.First is { } oldest && oldest.Value.ExpiresAt <= now) Remove(oldest.Value.Key);
    }

    private void Remove(string key)
    {
        if (!_byKey.TryGetValue(key, out var node)) return;
        _byKey.Remove(key);
        _oldestFirst.Remove(node);
    }

    private static Func<TimeSpan> MonotonicClock()
    {
        var running = Stopwatch.StartNew();
        return () => running.Elapsed;
    }

    private static string KeyOf(string token)
    {
        using var sha256 = SHA256.Create();
        return BitConverter.ToString(sha256.ComputeHash(Encoding.UTF8.GetBytes(token)));
    }

    private sealed class Entry
    {
        public Entry(string key, Dictionary<string, object> user, TimeSpan expiresAt)
        {
            Key = key;
            User = user;
            ExpiresAt = expiresAt;
        }

        public string Key { get; }
        public Dictionary<string, object> User { get; }
        public TimeSpan ExpiresAt { get; }
    }
}
