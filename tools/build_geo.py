# Builds compact IP->place lookup files for the Sigma dashboard from GeoLite2 City (ip-location-db CSV).
import sys, csv, gzip, json, struct, os
src, out = sys.argv[1], sys.argv[2]
os.makedirs(out, exist_ok=True)
labels = [['', '', '']]; index = {('', '', ''): 0}
def lid(key):
    if key not in index:
        index[key] = len(labels); labels.append(list(key))
    return index[key]
def build(fn, shift, width, outname):
    recs = []; prev = None
    with gzip.open(fn, 'rt') as f:
        for s, e, c, s1, s2, city, *_ in csv.reader(f):
            s = int(s) >> shift; e = int(e) >> shift
            key = (c, s1, city) if c == 'SA' else (c, '', '')
            if prev and prev[2] == key and prev[1] + 1 >= s: prev[1] = max(prev[1], e); continue
            if prev:
                recs.append((prev[0], lid(prev[2])))
                if prev[1] + 1 < s: recs.append((prev[1] + 1, 0))
            prev = [s, e, key]
    recs.append((prev[0], lid(prev[2]))); recs.append((prev[1] + 1, 0))
    fmt = '>IH' if width == 4 else '>QH'
    with open(os.path.join(out, outname), 'wb') as f:
        for s, i in recs:
            if s >= (1 << (8 * width)): continue
            f.write(struct.pack(fmt, s, i))
    print(outname, len(recs))
build(os.path.join(src, 'geolite2-city-ipv4-num.csv.gz'), 0, 4, 'v4.bin')
build(os.path.join(src, 'geolite2-city-ipv6-num.csv.gz'), 64, 8, 'v6.bin')
json.dump(labels, open(os.path.join(out, 'places.json'), 'w'), ensure_ascii=False, separators=(',', ':'))
print('labels', len(labels))
