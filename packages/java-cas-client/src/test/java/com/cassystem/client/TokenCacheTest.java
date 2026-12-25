package com.cassystem.client;

import org.junit.jupiter.api.Test;

import java.util.Map;
import java.util.Set;
import java.util.concurrent.TimeUnit;

import static org.junit.jupiter.api.Assertions.assertEquals;
import static org.junit.jupiter.api.Assertions.assertNotNull;
import static org.junit.jupiter.api.Assertions.assertNull;
import static org.junit.jupiter.api.Assertions.assertTrue;

class TokenCacheTest {
    private static final Map<String, Object> USER = Map.of("username", "asha");

    private long now = 5;
    private final TokenCache cache = new TokenCache(60, 3, () -> now);

    @Test
    void entriesAreKeyedBySha256() {
        cache.put("abc", USER);
        assertEquals(Set.of("ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad"), cache.entries.keySet());
    }

    @Test
    void expiredEntriesArePurgedWithoutBeingRead() {
        cache.put("first", USER);
        now += TimeUnit.SECONDS.toNanos(59);
        assertNotNull(cache.get("first"));
        now += TimeUnit.SECONDS.toNanos(1);
        cache.put("second", USER);
        assertEquals(Set.of(TokenCache.key("second")), cache.entries.keySet());
        assertNull(cache.get("first"));
    }

    @Test
    void theOldestEntryMakesRoomForANewOne() {
        for (String token : new String[]{"1", "2", "3", "4", "5"}) cache.put(token, USER);
        assertEquals(3, cache.entries.size());
        assertNull(cache.get("2"));
        assertNotNull(cache.get("3"));
        assertNotNull(cache.get("5"));
    }

    @Test
    void changingAReturnedUserDoesNotChangeTheEntry() {
        cache.put("token", USER);
        cache.get("token").put("username", "mallory");
        assertEquals(USER, cache.get("token"));
    }

    @Test
    void zeroSecondsKeepsNothing() {
        TokenCache off = new TokenCache(0);
        off.put("token", USER);
        assertTrue(off.entries.isEmpty());
    }
}
