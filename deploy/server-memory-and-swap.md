# Server memory: measuring SSR and managing swap

Run everything below on the server (QA/Production) over SSH. Commands that change the system need `sudo`.

## 1. Measuring the Inertia SSR Node process

Goal: find out how much memory the SSR Node process really needs, so swap and instance sizing rest on data.

### Process layout

Supervisor runs `php artisan inertia:start-ssr`, which spawns the Node process (`bootstrap/ssr/app.js`) as its child. Measure the **node** process, not the php parent. **NOTE:** if multiple `bootstrap/ssr/app.js` processes are running, prefix the child executable name with a portion of the name of the web directory for the site you wish to measure followed by the wildcard (`*`). For example, `fpn.*bootstrap/ssr/app.js`

### Find the PID

```bash
sudo supervisorctl status inertia-ssr      # shows the supervisor-managed PID (the php parent)
pgrep -af 'bootstrap/ssr/app.js'           # the node child; first column is the PID
```

Put the PID in a variable for the rest of this section:

```bash
SSR_PID=$(pgrep -f 'node.*bootstrap/ssr/app.js' | head -1); echo $SSR_PID
```

The PID changes every time SSR restarts (each deploy), so re-run this after a deploy.

### Read the numbers

```bash
grep -E 'VmRSS|VmHWM|VmSwap|VmPeak' /proc/$SSR_PID/status
```

| Field    | Meaning                                                                                         |
| -------- | ----------------------------------------------------------------------------------------------- |
| `VmRSS`  | Memory resident in RAM right now                                                                |
| `VmHWM`  | **High-water mark** of resident memory since the process started. This is the number to record. |
| `VmSwap` | How much of this process is currently swapped out                                               |
| `VmPeak` | Peak virtual size (less useful; includes unused mappings)                                       |

Values are in kB.

### Procedure

1. Note the time of the last deploy/SSR restart (`VmHWM` resets on restart): `ps -o lstart= -p $SSR_PID`.
2. Let real traffic hit the site for a while (a day is better than an hour). Optionally browse a variety of pages yourself: the home page, mill detail pages, state pages, a search or filtered map view.
3. Record `VmHWM`, `VmRSS` and `VmSwap` at several points (e.g. right after a restart, after some traffic, the next day).
4. Record the free-memory context at the same moment:

    ```bash
    free -m
    ```

5. Optional: watch it live while you click around.

    ```bash
    watch -n 5 "grep -E 'VmRSS|VmHWM|VmSwap' /proc/$SSR_PID/status"
    ```

### Interpreting

- If `VmHWM` levels off after the first few requests, the process is stable; use that plateau.
- If it keeps climbing across hours or days without leveling, suspect a leak; note the rate (kB per hour) and tell Claude.
- Size swap and the instance with the **sum** of the peaks of everything that runs together: php-fpm workers, the queue worker, SSR, nginx, MariaDB client and the OS, not just SSR. For a quick overview of the heaviest processes:

    ```bash
    ps -eo pid,user,rss,vsz,etime,args --sort=-rss | head -15    # rss in kB
    ```

### What to report back

The `VmHWM` and `VmRSS` values, how long the process had been up, roughly how much traffic it had seen, and the `free -m` output.

---

## 2. Swapfiles

Swap is disk space the kernel uses when RAM runs short. A swapfile is a regular file used for that. Commands below use `/srv/swapfile` as the example path (the QA one); substitute your path.

### Check current swap

```bash
swapon --show          # each swap area: NAME, TYPE, SIZE, USED, PRIO
free -h                # totals; the Swap: row
cat /proc/sys/vm/swappiness
grep swap /etc/fstab   # what is re-enabled at boot
df -h /srv             # free disk space on the filesystem holding the file
```

Who is using swap right now (per process, in kB, biggest first):

```bash
for f in /proc/[0-9]*/status; do
  awk '/^Name:/{n=$2} /^VmSwap:/{s=$2} END{if (s>0) print s, n}' "$f"
done | sort -rn | head
```

### Create a swapfile

Check disk space first (`df -h`). Example: 4 GB.

```bash
sudo fallocate -l 4G /srv/swapfile     # if fallocate fails or the filesystem doesn't support it:
# sudo dd if=/dev/zero of=/srv/swapfile bs=1M count=4096 status=progress
sudo chmod 600 /srv/swapfile           # must not be readable by other users
sudo mkswap /srv/swapfile
sudo swapon /srv/swapfile
swapon --show                          # verify
```

Make it permanent by adding this line to `/etc/fstab`:

```
/srv/swapfile none swap sw 0 0
```

Then test the fstab entry without rebooting:

```bash
sudo swapoff /srv/swapfile
sudo swapon -a
swapon --show
```

### Resize a swapfile

`swapoff` moves everything in the file back into RAM, so **make sure there is enough free RAM first**: `USED` in `swapon --show` must be comfortably less than the "available" column of `free -m`. If not, swapoff can stall or trigger the OOM killer. Do it at a quiet time.

```bash
sudo swapoff /srv/swapfile
sudo fallocate -l 4G /srv/swapfile     # new size; works for growing and shrinking
# (if fallocate isn't supported: sudo dd if=/dev/zero of=/srv/swapfile bs=1M count=4096 status=progress)
sudo chmod 600 /srv/swapfile
sudo mkswap /srv/swapfile              # must be redone after any size change
sudo swapon /srv/swapfile
swapon --show
```

The fstab line doesn't change, because it names the path and not the size. Note: `mkswap` gives the file a new UUID, which only matters if fstab refers to it by UUID (our line uses the path).

### Remove a swapfile

```bash
sudo swapoff /srv/swapfile
sudo rm /srv/swapfile
sudo nano /etc/fstab                   # delete its line
swapon --show                          # verify it is gone
```

### Swappiness (how eagerly the kernel swaps)

Lower values favor keeping things in RAM; 10 is common on servers.

```bash
cat /proc/sys/vm/swappiness                    # current value (default 60)
sudo sysctl vm.swappiness=10                   # until reboot
echo 'vm.swappiness=10' | sudo tee /etc/sysctl.d/99-swappiness.conf    # persist across reboots
sudo sysctl --system                           # reload and verify
```

### Troubleshooting

- `swapon: ... insecure permissions` → `sudo chmod 600 <file>`.
- `swapon: ... swapfile has holes` → the file was created sparse; recreate it with `dd` instead of `fallocate`.
- `swapoff` hangs or the server becomes slow → not enough free RAM to take the swapped pages back; wait, stop some services, or abort with Ctrl+C and retry later.
- Check the OOM killer history: `sudo journalctl -k | grep -i 'out of memory'` (or `dmesg -T | grep -i oom`).
