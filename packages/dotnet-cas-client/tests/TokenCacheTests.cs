using System.Collections;
using System.Reflection;
using System.Security.Cryptography;
using System.Text;
using Xunit;

namespace CasSystem.Client.Tests;

public sealed class TokenCacheTests
{
    private readonly Dictionary<string, object> _user = new() { ["username"] = "asha" };
    private readonly TokenCache _cache;
    private TimeSpan _now = TimeSpan.FromSeconds(5);

    public TokenCacheTests() => _cache = new TokenCache(60, 3, () => _now);

    private static string[] KeysOf(TokenCache cache)
    {
        var entries = typeof(TokenCache).GetField("_byKey", BindingFlags.NonPublic | BindingFlags.Instance)!;
        return ((IDictionary)entries.GetValue(cache)!).Keys.Cast<string>().ToArray();
    }

    private static string Sha256(string token) => BitConverter.ToString(SHA256.HashData(Encoding.UTF8.GetBytes(token)));

    [Fact]
    public void Entries_are_keyed_by_SHA256()
    {
        _cache.Put("token", _user);
        Assert.Equal([Sha256("token")], KeysOf(_cache));
    }

    [Fact]
    public void Expired_entries_are_purged_without_being_read()
    {
        _cache.Put("first", _user);
        _now += TimeSpan.FromSeconds(59);
        Assert.NotNull(_cache.Get("first"));
        _now += TimeSpan.FromSeconds(1);
        _cache.Put("second", _user);
        Assert.Equal([Sha256("second")], KeysOf(_cache));
        Assert.Null(_cache.Get("first"));
    }

    [Fact]
    public void The_oldest_entry_makes_room_for_a_new_one()
    {
        foreach (var token in new[] { "1", "2", "3", "4", "5" }) _cache.Put(token, _user);
        Assert.Equal(3, KeysOf(_cache).Length);
        Assert.Null(_cache.Get("2"));
        Assert.NotNull(_cache.Get("3"));
        Assert.NotNull(_cache.Get("5"));
    }

    [Fact]
    public void Changing_a_returned_user_does_not_change_the_entry()
    {
        _cache.Put("token", _user);
        _cache.Get("token")!["username"] = "mallory";
        Assert.Equal("asha", _cache.Get("token")!["username"]);
    }

    [Fact]
    public async Task Several_threads_can_use_it_at_the_same_time()
    {
        var cache = new TokenCache(60, 50, () => _now);
        var threads = Enumerable.Range(0, 8).Select(thread => Task.Factory.StartNew(() =>
        {
            for (var i = thread; i < 20_000; i++)
            {
                cache.Put("token " + i % 100, _user);
                cache.Get("token " + (i + 50) % 100);
                cache.Evict("token " + (i + 25) % 100);
            }
        }, TaskCreationOptions.LongRunning));
        await Task.WhenAll(threads).WaitAsync(TimeSpan.FromSeconds(60));
        Assert.InRange(KeysOf(cache).Length, 1, 50);
    }

    [Fact]
    public void Zero_seconds_keeps_nothing()
    {
        var off = new TokenCache(0);
        off.Put("token", _user);
        Assert.Empty(KeysOf(off));
    }
}
