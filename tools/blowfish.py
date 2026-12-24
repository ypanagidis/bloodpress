# Writes runtime/blowfish.blood: Blowfish's tables, which are the first digits of pi after the point.
# usage: python3 tools/blowfish.py > runtime/blowfish.blood
words = 18 + 1024
bits = words * 32 + 64
one = 1 << bits


def arctan_inverse(x):
    term = total = one // x
    n, sign = 3, -1
    while term:
        term //= x * x
        total += sign * (term // n)
        n, sign = n + 2, -sign
    return total


pi = 4 * (4 * arctan_inverse(5) - arctan_inverse(239))
fraction = pi - 3 * one
table = [(fraction >> (bits - 32 * (i + 1))) & 0xFFFFFFFF for i in range(words)]
assert table[0] == 0x243F6A88 and table[18] == 0xD1310BA6


def show(name, values):
    rows = [", ".join(f"0x{v:08x}" for v in values[i:i + 8]) for i in range(0, len(values), 8)]
    print(f"const {name}: [u32; {len(values)}] = [\n    " + ",\n    ".join(rows) + "\n]\n")


print("namespace php\n\n// Written by tools/blowfish.py. Do not edit.\n")
show("BLOWFISH_P", table[:18])
show("BLOWFISH_S", table[18:])
