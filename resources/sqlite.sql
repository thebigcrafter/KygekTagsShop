-- #! sqlite
-- #{ kygektagsshop

-- # { init
CREATE TABLE IF NOT EXISTS kygektagsshop
(
    player VARCHAR(32) PRIMARY KEY,
    tagid INT NOT NULL DEFAULT -1
);
-- # &
CREATE TABLE IF NOT EXISTS kygektagsshop_owned
(
    player VARCHAR(32) NOT NULL,
    tagid INT NOT NULL,
    PRIMARY KEY (player, tagid)
);
-- # &
INSERT OR IGNORE INTO kygektagsshop_owned (player, tagid)
SELECT player, tagid FROM kygektagsshop WHERE tagid >= 0;
-- # }

-- # { get
-- #    :player string
SELECT * FROM kygektagsshop
WHERE player = :player;
-- # }

-- # { insert
-- #    :player string
-- #    :tagid int
INSERT INTO kygektagsshop (player, tagid)
VALUES (:player, :tagid);
-- # }

-- # { update
-- #    :player string
-- #    :tagid int
UPDATE kygektagsshop
SET tagid = :tagid
WHERE player = :player;
-- # }

-- # { remove
-- #    :player string
DELETE FROM kygektagsshop WHERE player = :player;
-- # }

-- # { getall
SELECT * FROM kygektagsshop;
-- # }

-- # { get_owned
-- #    :player string
SELECT tagid FROM kygektagsshop_owned
WHERE player = :player
ORDER BY tagid;
-- # }

-- # { add_owned
-- #    :player string
-- #    :tagid int
INSERT OR IGNORE INTO kygektagsshop_owned (player, tagid)
VALUES (:player, :tagid);
-- # }

-- # { remove_owned
-- #    :player string
-- #    :tagid int
DELETE FROM kygektagsshop_owned
WHERE player = :player AND tagid = :tagid;
-- # }

-- # { remove_owned_and_select
-- #    :player string
-- #    :tagid int
DELETE FROM kygektagsshop_owned
WHERE player = :player AND tagid = :tagid;
-- # &
INSERT INTO kygektagsshop (player, tagid)
VALUES (:player, COALESCE((
    SELECT tagid FROM kygektagsshop_owned
    WHERE player = :player
    ORDER BY tagid
    LIMIT 1
), -1))
ON CONFLICT(player) DO UPDATE SET tagid = excluded.tagid;
-- # }

-- # { set_owned_active
-- #    :player string
-- #    :tagid int
INSERT OR IGNORE INTO kygektagsshop_owned (player, tagid)
VALUES (:player, :tagid);
-- # &
INSERT INTO kygektagsshop (player, tagid)
VALUES (:player, :tagid)
ON CONFLICT(player) DO UPDATE SET tagid = excluded.tagid;
-- # }

-- # { set_active
-- #    :player string
-- #    :tagid int
INSERT INTO kygektagsshop (player, tagid)
VALUES (:player, :tagid)
ON CONFLICT(player) DO UPDATE SET tagid = excluded.tagid;
-- # }

-- # }
