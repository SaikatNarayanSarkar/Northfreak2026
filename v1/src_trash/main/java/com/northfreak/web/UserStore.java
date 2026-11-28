package com.northfreak.web;

import java.io.IOException;
import java.io.InputStream;
import java.util.HashMap;
import java.util.Map;
import java.util.Properties;

public class UserStore {
    private static final Map<String, String> users = new HashMap<>();

    static {
        try (InputStream in = UserStore.class.getClassLoader().getResourceAsStream("users.properties")) {
            if (in != null) {
                Properties p = new Properties();
                p.load(in);
                for (String name : p.stringPropertyNames()) {
                    users.put(name, p.getProperty(name));
                }
            }
        } catch (IOException e) {
            throw new RuntimeException(e);
        }
    }

    public static String getUserEntry(String userId) {
        // try current cache first
        String v = users.get(userId);
        if (v != null) return v;

        // if not found, attempt to reload properties (handles runtime edits to users.properties)
        synchronized (users) {
            try (InputStream in = UserStore.class.getClassLoader().getResourceAsStream("users.properties")) {
                if (in != null) {
                    Properties p = new Properties();
                    p.load(in);
                    for (String name : p.stringPropertyNames()) {
                        users.put(name, p.getProperty(name));
                    }
                }
            } catch (IOException e) {
                // ignore reload failure, return current value (may be null)
            }
        }
        return users.get(userId);
    }
}
