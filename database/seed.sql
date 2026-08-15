USE simple_analytics;

INSERT INTO clients (name, domain, token)
VALUES ('Acme demo website', 'http://client.local', 'myclienttoken')
ON DUPLICATE KEY UPDATE
    name = VALUES(name),
    domain = VALUES(domain);
