# The benchmark on a server

One run of [the scaling benchmark](scaling.md) on a server like a production one: nginx, PHP-FPM, MariaDB and Redis.
**Not done yet.** It shows how the site behaves on hardware that people rent. Compare the ratios with those of a
development machine, for example the index against `WP_Query`, and not the times: the processors differ.

## What to rent

- **Ubuntu 24.04, 4 vCPUs, 8 GB of memory, 40 GB of disk**, billed by the hour. Take dedicated vCPUs: shared ones
  depend on the neighbours, so two runs can differ. The database gets half of the memory, and the tables with 100
  thousand properties take about 3 GB. With 4 GB of memory the largest volume would read from the disk.
- Any provider. Write down the name of the plan and the processor: they belong in the report.
- **Cost: about 1 to 5 US dollars for a day, an estimate.** Look at the price per hour before you order, and at the
  separate price of a public IPv4 address.
- It needs an SSH key and no domain. The site listens only to the server itself, so the firewall of the provider can
  close everything but SSH.

## Time

| Step | Time |
| --- | --- |
| Creating the server | a few minutes |
| Preparing it | 1 minute in a container on a fast laptop, more on a small server |
| Measuring | 2 to 4 hours, an estimate: a fast laptop needed 1 hour 40 minutes, but the generator uses one CPU, and here the script also deletes the smaller volume before it writes the next one |

Start it and come back later. The server costs money until it is deleted, not until the script ends.

## Preparing

On the server, as root. The script takes the whole server over, so it wants to be told that the server is a throwaway
one. It also stops when it finds nginx, Apache, MySQL, MariaDB, PostgreSQL or Redis, when something listens to one of
their ports, or when the checkout already has an `.env`. A second run is allowed: `/etc/mbre-benchmark-server` marks a
server that this script has prepared, and these checks are skipped there. The mark never expires, so do not use the
server for anything else afterwards.

```bash
apt-get update && apt-get install -y git tmux
```

```bash
git clone https://github.com/MaksymBerezhnoy/real-estate-platform.git /var/www/mbre
```

```bash
/var/www/mbre/bin/setup-benchmark-server.sh --throwaway-server
```

It installs the packages, builds the site, downloads the photo set and makes the passwords. They stay in `.env` on the
server, and nobody needs them.

## Measuring

In `tmux`, so that a lost connection does not end it. First a small volume, which shows that everything works:

```bash
tmux
```

```bash
cd /var/www/mbre && export HOME=/var/cache/mbre-benchmark BENCH_DB=mbre_bench BENCH_URL=http://127.0.0.1 BENCH_OUT=/var/cache/mbre-benchmark/out
```

```bash
sudo -u www-data -E bin/benchmark-scaling.sh 200
```

Then the real ones, with the plan of the provider in the description:

```bash
rm -r "$BENCH_OUT" && sudo -u www-data -E BENCH_MACHINE='<plan>, 4 vCPUs, 8 GB' bin/benchmark-scaling.sh
```

`BENCH_URL` times the pages of nginx with PHP-FPM. Every volume uses the one database that nginx serves.

## Taking the numbers and deleting the server

On your own computer. The files hold numbers, the versions and the description from `BENCH_MACHINE`, no address and no
password:

```bash
scp -r root@<address>:/var/cache/mbre-benchmark/out ./vps-results
```

Then delete the server **in the panel of the provider**, together with its disk and snapshots, and check that it is no
longer in the list: a stopped server is usually still paid for. The files go to `docs/benchmarks/data/vps/` in a
separate pull request, with the tables in the section "The same on a server" of `scaling.md`.
