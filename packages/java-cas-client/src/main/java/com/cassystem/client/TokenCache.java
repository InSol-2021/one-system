package com.cassystem.client;

import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;
import java.security.NoSuchAlgorithmException;
import java.util.HexFormat;
import java.util.Iterator;
import java.util.LinkedHashMap;
import java.util.Map;
import java.util.concurrent.TimeUnit;
import java.util.function.LongSupplier;

/**
 * Users of recently validated tokens, keyed by SHA-256 of the token.
 *
 * <p>Only used when {@link CasConfig#tokenCacheTtlSeconds(int)} is set. Every entry
 * lives equally long, so the oldest entry is always the next to expire.</p>
 */
final class TokenCache {
    private static final int MAX_ENTRIES = 10_000;

    record Entry(Map<String, Object> user, long expiresAt) {}

    final Map<String, Entry> entries = new LinkedHashMap<>();
    private final long ttlNanos;
    private final int maxEntries;
    private final LongSupplier nanoClock;

    TokenCache(int ttlSeconds) {
        this(ttlSeconds, MAX_ENTRIES, System::nanoTime);
    }

    TokenCache(int ttlSeconds, int maxEntries, LongSupplier nanoClock) {
        this.ttlNanos = TimeUnit.SECONDS.toNanos(ttlSeconds);
        this.maxEntries = maxEntries;
        this.nanoClock = nanoClock;
    }

    synchronized void put(String token, Map<String, Object> user) {
        if (ttlNanos <= 0) return;
        purge();
        String key = key(token);
        entries.remove(key);
        if (entries.size() >= maxEntries) removeOldest();
        entries.put(key, new Entry(new LinkedHashMap<>(user), nanoClock.getAsLong() + ttlNanos));
    }

    synchronized Map<String, Object> get(String token) {
        purge();
        Entry entry = entries.get(key(token));
        return entry == null ? null : new LinkedHashMap<>(entry.user());
    }

    synchronized void evict(String token) {
        purge();
        entries.remove(key(token));
    }

    private void purge() {
        long now = nanoClock.getAsLong();
        Iterator<Entry> oldestFirst = entries.values().iterator();
        while (oldestFirst.hasNext() && oldestFirst.next().expiresAt() - now <= 0) oldestFirst.remove();
    }

    private void removeOldest() {
        Iterator<Entry> oldestFirst = entries.values().iterator();
        oldestFirst.next();
        oldestFirst.remove();
    }

    static String key(String token) {
        try {
            byte[] hash = MessageDigest.getInstance("SHA-256").digest(token.getBytes(StandardCharsets.UTF_8));
            return HexFormat.of().formatHex(hash);
        } catch (NoSuchAlgorithmException e) {
            throw new IllegalStateException("Every Java runtime must support SHA-256", e);
        }
    }
}
