# The prototype's world, for comparing a rebuilt screen with the prototype

Faithful compares layout, and layout follows content: a teacher with three
classes on Wednesday and one with none draw different pages. So a rebuilt
screen is checked against a database holding the prototype's OWN content —
the same teacher, classes, times, rooms and children — at the prototype's
"now", **Saturday 5 December 2026, 18:30 Lagos**.

`world.json` is the prototype's data read out of its page
(`window.__mam.D`, `STU`). `seed.php` turns it into rows through the
libraries (never raw where a library exists), and refuses any database that
is not a SQLite file named `proto*.db`.

## Steps

1. A clock shim, so PHP believes it is that Saturday evening. Nothing in the
   product reads a fake clock; this is outside the repo on purpose. Build it
   once from the C below (`gcc -shared -fPIC -o shim.so shim.c -ldl`):

   ```c
   #define _GNU_SOURCE
   #include <time.h>
   #include <sys/time.h>
   #include <dlfcn.h>
   #include <stdlib.h>
   static long off(void){ const char*s=getenv("FAKE_OFFSET"); return s?atol(s):0; }
   time_t time(time_t*t){ static time_t(*r)(time_t*)=0; if(!r) r=dlsym(RTLD_NEXT,"time"); time_t v=r(0)+off(); if(t)*t=v; return v; }
   int gettimeofday(struct timeval*tv, void*tz){ static int(*r)(struct timeval*,void*)=0; if(!r) r=dlsym(RTLD_NEXT,"gettimeofday"); int x=r(tv,tz); if(tv) tv->tv_sec+=off(); return x; }
   int clock_gettime(clockid_t c, struct timespec*ts){ static int(*r)(clockid_t,struct timespec*)=0; if(!r) r=dlsym(RTLD_NEXT,"clock_gettime"); int x=r(c,ts); if(ts && (c==CLOCK_REALTIME||c==CLOCK_REALTIME_COARSE)) ts->tv_sec+=off(); return x; }
   ```

2. Seed and serve (the router is CLAUDE.md's "Running the app locally"):

   ```bash
   OFF=$(( $(date -u -d '2026-12-05 17:30:00' +%s) - $(date -u +%s) ))
   DB_DSN=sqlite:/tmp/proto-teach.db FAKE_OFFSET=$OFF LD_PRELOAD=/path/shim.so \
     php docs/design/2026-12-prototype/fixtures/seed.php
   DB_DSN=sqlite:/tmp/proto-teach.db FAKE_OFFSET=$OFF LD_PRELOAD=/path/shim.so \
     php -S 127.0.0.1:8098 router.php
   ```

3. Sign in as `teacher@example.test` / `Faithful-check-1`, save the storage
   state, and run Faithful with `--auth` against `#teach/…` on the design and
   the rebuilt page on the build.

⚠️ SQLite's `CURRENT_TIMESTAMP` is not shifted by the shim (CLAUDE.md, "Loose
ends"), so a default-stamped column carries the real date. The seed writes
the dates that matter explicitly.

What the seed does not hold yet is added as each area is rebuilt.
