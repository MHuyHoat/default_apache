#!/usr/bin/env python3
"""
Sinh bộ bài tập DMOJ (~110 bài) cho hub, phân theo chủ đề và độ khó.

Cách làm: mỗi bài có hàm solve() (lời giải chuẩn) và hàm gen() (sinh input),
nên output luôn được tính từ lời giải — không bao giờ lệch đáp án.

Chạy:
    python3 bin/generate_dmoj_problems.py
Kết quả:
    storage/dmoj/problems/<CODE>/init.yml, test/*.in, test/*.out
    storage/dmoj/packages/<CODE>.dmoj.zip
    storage/dmoj/manifest.json
"""

import json
import math
import random
import shutil
import zipfile
from collections import Counter, deque
from functools import reduce
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / "storage" / "dmoj"
PROBLEMS = []


def add(code, title, topic, difficulty, statement, input_spec, output_spec,
        samples, gen, solve, limits="1s", memory="256m", tests=15):
    PROBLEMS.append({
        "code": code, "title": title, "topic": topic, "difficulty": difficulty,
        "statement": statement, "input_spec": input_spec, "output_spec": output_spec,
        "samples": samples, "gen": gen, "solve": solve,
        "limits": limits, "memory": memory, "tests": tests,
    })


# ---------------------------------------------------------------- helpers
def rnd_int(rng, lo, hi):
    return rng.randint(lo, hi)

def rnd_seq(rng, n, lo, hi):
    return " ".join(str(rng.randint(lo, hi)) for _ in range(n))

def ints(text):
    return [int(x) for x in text.split()]

def one(text):
    return int(text.strip())

def int_list_case(n_range, lo, hi):
    """gen cho dạng: 1 dòng n, 1 dòng dãy."""
    def gen(rng):
        n = rng.randint(*n_range)
        return f"{n}\n{rnd_seq(rng, n, lo, hi)}"
    return gen

def split_lines(text):
    return text.strip().split("\n")

def is_prime(n):
    if n < 2:
        return False
    if n % 2 == 0:
        return n == 2
    d = 3
    while d * d <= n:
        if n % d == 0:
            return False
        d += 2
    return True

def sieve(n):
    flags = [True] * (n + 1)
    flags[0] = False
    if n >= 1:
        flags[1] = False
    i = 2
    while i * i <= n:
        if flags[i]:
            for j in range(i * i, n + 1, i):
                flags[j] = False
        i += 1
    return flags

def divisors(n):
    out = []
    i = 1
    while i * i <= n:
        if n % i == 0:
            out.append(i)
            if i != n // i:
                out.append(n // i)
        i += 1
    return sorted(out)

def lis_len(arr):
    if not arr:
        return 0
    dp = [1] * len(arr)
    for i in range(len(arr)):
        for j in range(i):
            if arr[j] < arr[i]:
                dp[i] = max(dp[i], dp[j] + 1)
    return max(dp)

def lnds_len(arr):
    if not arr:
        return 0
    dp = [1] * len(arr)
    for i in range(len(arr)):
        for j in range(i):
            if arr[j] <= arr[i]:
                dp[i] = max(dp[i], dp[j] + 1)
    return max(dp)

def knapsack(weights, values, cap):
    dp = [0] * (cap + 1)
    for w, v in zip(weights, values):
        for c in range(cap, w - 1, -1):
            dp[c] = max(dp[c], dp[c - w] + v)
    return dp[cap]

def min_coins(coins, target):
    INF = float("inf")
    dp = [0] + [INF] * target
    for amount in range(1, target + 1):
        for coin in coins:
            if coin <= amount:
                dp[amount] = min(dp[amount], dp[amount - coin] + 1)
    return -1 if dp[target] == INF else int(dp[target])

def max_subarray(arr):
    best = cur = arr[0]
    for v in arr[1:]:
        cur = max(v, cur + v)
        best = max(best, cur)
    return best

def triangle_best(rows):
    best = rows[-1][:]
    for row in reversed(rows[:-1]):
        best = [max(best[i], best[i + 1]) + row[i] for i in range(len(row))]
    return best[0]

def subset_sum_count(arr, target):
    MOD = 10 ** 9 + 7
    dp = [0] * (target + 1)
    dp[0] = 1
    for v in arr:
        for s in range(target, v - 1, -1):
            dp[s] = (dp[s] + dp[s - v]) % MOD
    return dp[target]

def brackets_ok(text):
    pairs = {")": "(", "]": "[", "}": "{"}
    stack = []
    for ch in text:
        if ch in "([{":
            stack.append(ch)
        elif ch in pairs:
            if not stack or stack.pop() != pairs[ch]:
                return "KHONG"
    return "CO" if not stack else "KHONG"

def bracket_depth(text):
    depth = best = 0
    for ch in text:
        if ch == "(":
            depth += 1
            best = max(best, depth)
        else:
            depth -= 1
    return best


def compress(text):
    return "".join(f"{ch}{len(list(group))}" for ch, group in __import__("itertools").groupby(text))

def next_permutation(arr):
    n = len(arr)
    i = n - 2
    while i >= 0 and arr[i] >= arr[i + 1]:
        i -= 1
    if i < 0:
        return None
    j = n - 1
    while arr[j] <= arr[i]:
        j -= 1
    arr = arr[:]
    arr[i], arr[j] = arr[j], arr[i]
    return arr[:i + 1] + sorted(arr[i + 1:])

def min_coin_solution(text):
    head, coins_line = split_lines(text)[:2]
    _, target = map(int, head.split())
    return str(min_coins(ints(coins_line), target))

def knapsack_solution(text):
    lines = split_lines(text)
    _, cap = map(int, lines[0].split())
    return str(knapsack(ints(lines[1]), ints(lines[2]), cap))


# =====================================================================
# NHẬP XUẤT
# =====================================================================
add("HELLO", "Xin chào", "Nhập xuất", "easy",
    "In ra dòng chữ: Xin chao DMOJ",
    "Không có dữ liệu vào.", "Một dòng duy nhất.",
    [("", "Xin chao DMOJ")], lambda r: "", lambda s: "Xin chao DMOJ", tests=3)

add("TONG2SO", "Tổng hai số", "Nhập xuất", "easy",
    "Cho hai số nguyên a, b. Tính a + b.",
    "Một dòng gồm hai số nguyên a, b (|a|,|b| ≤ 10^9).",
    "Một số nguyên là tổng a + b.",
    [("1 2", "3")],
    lambda r: f"{rnd_int(r,-10**9,10**9)} {rnd_int(r,-10**9,10**9)}",
    lambda s: str(sum(ints(s))))

add("HIEU2SO", "Hiệu hai số", "Nhập xuất", "easy",
    "Cho hai số nguyên a, b. Tính a − b.",
    "Một dòng gồm hai số nguyên.", "Một số nguyên là hiệu a − b.",
    [("5 3", "2")],
    lambda r: f"{rnd_int(r,-10**9,10**9)} {rnd_int(r,-10**9,10**9)}",
    lambda s: str((lambda a, b: a - b)(*ints(s))))

add("TICH2SO", "Tích hai số", "Nhập xuất", "easy",
    "Cho hai số nguyên a, b. Tính a × b.",
    "Một dòng gồm a, b (|a|,|b| ≤ 10^9).", "Một số nguyên là tích.",
    [("4 5", "20")],
    lambda r: f"{rnd_int(r,-10**6,10**6)} {rnd_int(r,-10**6,10**6)}",
    lambda s: str((lambda a, b: a * b)(*ints(s))))

add("THUONGDU", "Phép chia có dư", "Nhập xuất", "easy",
    "Cho hai số nguyên dương a, b. In thương nguyên và số dư của a chia b.",
    "Một dòng gồm a, b (1 ≤ b ≤ a ≤ 10^9).",
    "Hai số: thương, số dư.",
    [("17 5", "3 2")],
    lambda r: (lambda b: f"{rnd_int(r,b,10**6)} {b}")(rnd_int(r,1,1000)),
    lambda s: (lambda a, b: f"{a // b} {a % b}")(*ints(s)))

add("CHUVI", "Chu vi và diện tích hình chữ nhật", "Nhập xuất", "easy",
    "Cho chiều dài a, chiều rộng b. Tính chu vi và diện tích.",
    "Một dòng gồm a, b (1 ≤ a, b ≤ 10^6).", "Chu vi, diện tích.",
    [("4 3", "14 12")],
    lambda r: f"{rnd_int(r,1,10**6)} {rnd_int(r,1,10**6)}",
    lambda s: (lambda a, b: f"{2*(a+b)} {a*b}")(*ints(s)))

add("DOIGIAY", "Đổi giây", "Nhập xuất", "easy",
    "Cho số giây t. Đổi sang dạng giờ:phút:giây.",
    "Một số nguyên t (0 ≤ t ≤ 10^6).", "Dạng h:m:s.",
    [("3661", "1:1:1")],
    lambda r: str(rnd_int(r,0,10**6)),
    lambda s: (lambda t: f"{t//3600}:{t%3600//60}:{t%60}")(one(s)))

add("SODAO", "Số đảo ngược", "Nhập xuất", "easy",
    "Cho số nguyên dương n. In số đảo ngược (bỏ số 0 vô nghĩa ở đầu).",
    "Một số nguyên n (1 ≤ n ≤ 10^9).", "Số đảo ngược.",
    [("12345", "54321"), ("1200", "21")],
    lambda r: str(rnd_int(r,1,10**9)),
    lambda s: str(int(s.strip()[::-1])))

add("TONGCHUSO", "Tổng các chữ số", "Nhập xuất", "easy",
    "Cho số nguyên dương n. Tính tổng các chữ số.",
    "Một số nguyên n (1 ≤ n ≤ 10^18).", "Tổng các chữ số.",
    [("1234", "10")],
    lambda r: str(rnd_int(r,1,10**18)),
    lambda s: str(sum(int(c) for c in s.strip())))

add("DEMCHUSO", "Đếm số chữ số", "Nhập xuất", "easy",
    "Cho số nguyên dương n. Đếm số chữ số.",
    "Một số nguyên n (1 ≤ n ≤ 10^18).", "Số chữ số.",
    [("987654", "6")],
    lambda r: str(rnd_int(r,1,10**18)),
    lambda s: str(len(s.strip())))

add("TONGDEN", "Tổng từ 1 đến n", "Nhập xuất", "easy",
    "Cho n. Tính 1 + 2 + ... + n.",
    "Một số nguyên n (1 ≤ n ≤ 10^9).", "Tổng cần tính.",
    [("10", "55")],
    lambda r: str(rnd_int(r,1,10**9)),
    lambda s: str((lambda n: n * (n + 1) // 2)(one(s))))

add("DTHT", "Diện tích hình tròn", "Nhập xuất", "easy",
    "Cho bán kính r. Tính diện tích hình tròn, 3 chữ số thập phân (π = 3.14159).",
    "Số thực r (0 < r ≤ 1000).", "Diện tích, 3 chữ số thập phân.",
    [("2", "12.566")],
    lambda r: str(rnd_int(r,1,1000)),
    lambda s: f"{3.14159 * float(s.strip()) ** 2:.3f}")


# =====================================================================
# RẼ NHÁNH
# =====================================================================
add("CHANLE", "Chẵn hay lẻ", "Rẽ nhánh", "easy",
    'Cho n. In "CHAN" nếu chẵn, ngược lại "LE".',
    "Một số nguyên n (|n| ≤ 10^9).", "CHAN hoặc LE.",
    [("4", "CHAN"), ("7", "LE")],
    lambda r: str(rnd_int(r,-10**9,10**9)),
    lambda s: "CHAN" if one(s) % 2 == 0 else "LE")

add("MAX3SO", "Số lớn nhất trong ba số", "Rẽ nhánh", "easy",
    "Cho ba số nguyên a, b, c. In số lớn nhất.",
    "Một dòng gồm ba số nguyên.", "Số lớn nhất.",
    [("1 5 3", "5")],
    lambda r: f"{rnd_int(r,-10**6,10**6)} {rnd_int(r,-10**6,10**6)} {rnd_int(r,-10**6,10**6)}",
    lambda s: str(max(ints(s))))

add("SAPXEP3SO", "Sắp xếp ba số", "Rẽ nhánh", "easy",
    "Cho ba số nguyên. In theo thứ tự tăng dần.",
    "Một dòng gồm ba số nguyên.", "Ba số tăng dần.",
    [("3 1 2", "1 2 3")],
    lambda r: f"{rnd_int(r,1,100)} {rnd_int(r,1,100)} {rnd_int(r,1,100)}",
    lambda s: " ".join(map(str, sorted(ints(s)))))

add("TAMGIAC", "Kiểm tra tam giác", "Rẽ nhánh", "easy",
    'Cho ba số nguyên dương. In "CO" nếu là ba cạnh tam giác, ngược lại "KHONG".',
    "Một dòng gồm a, b, c (1 ≤ a,b,c ≤ 10^6).", "CO hoặc KHONG.",
    [("3 4 5", "CO"), ("1 2 10", "KHONG")],
    lambda r: (lambda a, b: f"{a} {b} {rnd_int(r,max(1,abs(a-b)+1),a+b+3)}")(
        rnd_int(r,1,100), rnd_int(r,1,100)),
    lambda s: (lambda a, b, c: "CO" if a+b > c and a+c > b and b+c > a else "KHONG")(*ints(s)))

add("NAMNHUAN", "Năm nhuận", "Rẽ nhánh", "easy",
    'Cho năm y. In "NHUAN" nếu là năm nhuận, ngược lại "THUONG".\n'
    "Năm nhuận: chia hết cho 4 nhưng không chia hết cho 100, hoặc chia hết cho 400.",
    "Một số nguyên y (1 ≤ y ≤ 10^6).", "NHUAN hoặc THUONG.",
    [("2024", "NHUAN"), ("1900", "THUONG"), ("2000", "NHUAN")],
    lambda r: str(rnd_int(r,1,3000)),
    lambda s: (lambda y: "NHUAN" if (y % 4 == 0 and y % 100 != 0) or y % 400 == 0 else "THUONG")(one(s)))

add("XEPLOAI", "Xếp loại học lực", "Rẽ nhánh", "easy",
    "Cho điểm trung bình d. Xếp loại:\nd ≥ 8.0 GIOI\n6.5 ≤ d < 8.0 KHA\n"
    "5.0 ≤ d < 6.5 TRUNGBINH\nd < 5.0 YEU",
    "Số thực d (0 ≤ d ≤ 10).", "Một trong bốn chuỗi xếp loại.",
    [("8.5", "GIOI"), ("7.0", "KHA"), ("4.0", "YEU")],
    lambda r: f"{rnd_int(r,0,100)/10:.1f}",
    lambda s: (lambda d: "GIOI" if d >= 8 else "KHA" if d >= 6.5
               else "TRUNGBINH" if d >= 5 else "YEU")(float(s.strip())))

add("PHUONGT", "Phương trình bậc nhất", "Rẽ nhánh", "medium",
    'Giải ax + b = 0. In "VN" nếu vô nghiệm, "VSN" nếu vô số nghiệm, '
    "ngược lại in nghiệm với 2 chữ số thập phân.",
    "Một dòng gồm a, b.", "Kết quả theo mô tả.",
    [("2 4", "-2.00"), ("0 0", "VSN"), ("0 5", "VN")],
    lambda r: f"{rnd_int(r,-10,10)} {rnd_int(r,-10,10)}",
    lambda s: (lambda a, b: "VSN" if a == 0 and b == 0 else "VN" if a == 0
               else f"{-b/a:.2f}")(*map(float, s.split())))

add("SOPHUONG", "Số chính phương", "Rẽ nhánh", "easy",
    'Cho n. In "CO" nếu là số chính phương, ngược lại "KHONG".',
    "Một số nguyên n (1 ≤ n ≤ 10^12).", "CO hoặc KHONG.",
    [("16", "CO"), ("20", "KHONG")],
    lambda r: str(rnd_int(r,1,10**6) ** 2 if r.random() < .5 else rnd_int(r,1,10**12)),
    lambda s: (lambda n: "CO" if math.isqrt(n) ** 2 == n else "KHONG")(one(s)))

add("DAU", "Dấu của số", "Rẽ nhánh", "easy",
    'Cho n khác 0. In "AM" nếu âm, "DUONG" nếu dương.',
    "Một số nguyên n (−10^9 ≤ n ≤ 10^9, n ≠ 0).", "AM hoặc DUONG.",
    [("-5", "AM"), ("7", "DUONG")],
    lambda r: str(rnd_int(r,1,10**9) * r.choice([-1,1])),
    lambda s: "AM" if one(s) < 0 else "DUONG")

add("MAXABS", "Số có trị tuyệt đối lớn hơn", "Rẽ nhánh", "easy",
    "Cho a, b. In số có trị tuyệt đối lớn hơn (bằng nhau thì in a).",
    "Một dòng gồm a, b.", "Số thỏa mãn.",
    [("-7 3", "-7")],
    lambda r: f"{rnd_int(r,-10**9,10**9)} {rnd_int(r,-10**9,10**9)}",
    lambda s: (lambda a, b: str(a if abs(a) >= abs(b) else b))(*ints(s)))

add("TONG_ABS", "Tổng trị tuyệt đối", "Rẽ nhánh", "easy",
    "Cho ba số nguyên. Tính tổng trị tuyệt đối.",
    "Một dòng gồm a, b, c.", "Tổng trị tuyệt đối.",
    [("-1 2 -3", "6")],
    lambda r: f"{rnd_int(r,-10**9,10**9)} {rnd_int(r,-10**9,10**9)} {rnd_int(r,-10**9,10**9)}",
    lambda s: str(sum(abs(v) for v in ints(s))))

add("SNT_NHO_HON", "Số nguyên tố nhỏ nhất lớn hơn n", "Rẽ nhánh", "medium",
    "Cho n. Tìm số nguyên tố nhỏ nhất lớn hơn n.",
    "Một số nguyên n (1 ≤ n ≤ 10^6).", "Số nguyên tố cần tìm.",
    [("8", "11")],
    lambda r: str(rnd_int(r,1,10**5)),
    lambda s: str(next(k for k in range(one(s) + 1, one(s) + 10000) if is_prime(k))))

add("BON_SO_MAX", "Tổng ba số lớn nhất", "Rẽ nhánh", "medium",
    "Cho bốn số nguyên. In tổng của ba số lớn nhất.",
    "Một dòng gồm bốn số nguyên (|a_i| ≤ 10^9).", "Tổng ba số lớn nhất.",
    [("1 2 3 4", "9")],
    lambda r: " ".join(str(rnd_int(r,-10**6,10**6)) for _ in range(4)),
    lambda s: str(sum(sorted(ints(s))[-3:])))


# =====================================================================
# VÒNG LẶP
# =====================================================================
add("DEMUOC", "Đếm ước số", "Vòng lặp", "medium",
    "Cho n. Đếm số ước dương của n.",
    "Một số nguyên n (1 ≤ n ≤ 10^12).", "Số ước dương.",
    [("12", "6")],
    lambda r: str(rnd_int(r,1,10**6)),
    lambda s: str(len(divisors(one(s)))))

add("LIETKEUOC", "Liệt kê ước số", "Vòng lặp", "medium",
    "Cho n. In tất cả ước dương tăng dần.",
    "Một số nguyên n (1 ≤ n ≤ 10^5).", "Các ước cách nhau bởi dấu cách.",
    [("12", "1 2 3 4 6 12")],
    lambda r: str(rnd_int(r,1,10**4)),
    lambda s: " ".join(map(str, divisors(one(s)))))

add("GIAITHUA", "Giai thừa", "Vòng lặp", "easy",
    "Cho n (0 ≤ n ≤ 12). Tính n!, quy ước 0! = 1.",
    "Một số nguyên n (0 ≤ n ≤ 12).", "Giá trị n!.",
    [("5", "120"), ("0", "1")],
    lambda r: str(rnd_int(r,0,12)),
    lambda s: str(reduce(lambda a, b: a * b, range(1, one(s) + 1), 1)))

add("TONGNGHICHDAO", "Tổng nghịch đảo", "Vòng lặp", "medium",
    "Tính S = 1 + 1/2 + ... + 1/n, in 4 chữ số thập phân.",
    "Một số nguyên n (1 ≤ n ≤ 10^5).", "Giá trị S.",
    [("3", "1.8333")],
    lambda r: str(rnd_int(r,1,20000)),
    lambda s: f"{sum(1 / i for i in range(1, one(s) + 1)):.4f}")

add("FIBO", "Số Fibonacci thứ n", "Vòng lặp", "medium",
    "F(0)=0, F(1)=1, F(n)=F(n−1)+F(n−2). In F(n).",
    "Một số nguyên n (0 ≤ n ≤ 90).", "Số Fibonacci thứ n.",
    [("10", "55")],
    lambda r: str(rnd_int(r,0,90)),
    lambda s: str(reduce(lambda ab, _: (ab[1], ab[0] + ab[1]), range(one(s)), (0, 1))[0]))

add("BCNN", "Bội số chung nhỏ nhất", "Vòng lặp", "medium",
    "Cho a, b nguyên dương. Tính BCNN(a, b).",
    "Một dòng gồm a, b (1 ≤ a, b ≤ 10^9).", "BCNN.",
    [("4 6", "12")],
    lambda r: f"{rnd_int(r,1,10**6)} {rnd_int(r,1,10**6)}",
    lambda s: (lambda a, b: str(a * b // math.gcd(a, b)))(*ints(s)))

add("UCLN", "Ước chung lớn nhất", "Vòng lặp", "easy",
    "Cho a, b nguyên dương. Tính UCLN.",
    "Một dòng gồm a, b (1 ≤ a, b ≤ 10^9).", "UCLN(a, b).",
    [("12 18", "6")],
    lambda r: f"{rnd_int(r,1,10**9)} {rnd_int(r,1,10**9)}",
    lambda s: str(math.gcd(*ints(s))))

add("TONGLE", "Tổng các số lẻ", "Vòng lặp", "easy",
    "Cho n. Tính tổng các số lẻ trong [1, n].",
    "Một số nguyên n (1 ≤ n ≤ 10^6).", "Tổng các số lẻ.",
    [("7", "16")],
    lambda r: str(rnd_int(r,1,10**5)),
    lambda s: str(sum(range(1, one(s) + 1, 2))))

add("TONGUOC", "Tổng các ước", "Vòng lặp", "medium",
    "Cho n. Tính tổng các ước dương.",
    "Một số nguyên n (1 ≤ n ≤ 10^9).", "Tổng các ước.",
    [("12", "28")],
    lambda r: str(rnd_int(r,1,10**5)),
    lambda s: str(sum(divisors(one(s)))))

add("DEM0_GIAITHUA", "Chữ số 0 tận cùng của n!", "Vòng lặp", "hard",
    "Cho n. Đếm số chữ số 0 tận cùng của n! (không cần tính n!).",
    "Một số nguyên n (1 ≤ n ≤ 10^9).", "Số chữ số 0 tận cùng.",
    [("10", "2"), ("25", "6")],
    lambda r: str(rnd_int(r,1,10**9)),
    lambda s: str(sum(one(s) // (5 ** k) for k in range(1, 15) if 5 ** k <= one(s))))

add("SOHT", "Số hoàn hảo", "Vòng lặp", "medium",
    'Số hoàn hảo bằng tổng các ước dương nhỏ hơn nó. In "CO" nếu n hoàn hảo, ngược lại "KHONG".',
    "Một số nguyên n (1 ≤ n ≤ 10^7).", "CO hoặc KHONG.",
    [("6", "CO"), ("12", "KHONG")],
    lambda r: str(r.choice([6,28,496,8128]) if r.random() < .35 else rnd_int(r,1,50000)),
    lambda s: (lambda n: "CO" if n > 1 and sum(d for d in divisors(n) if d != n) == n else "KHONG")(one(s)))

add("BANGCUUCHUONG", "Bảng cửu chương", "Vòng lặp", "easy",
    "Cho n (1..9). In 9 dòng dạng: n x i = tích.",
    "Một số nguyên n (1 ≤ n ≤ 9).", "9 dòng bảng cửu chương.",
    [("2", "2 x 1 = 2\n2 x 2 = 4\n...")],
    lambda r: str(rnd_int(r,1,9)),
    lambda s: "\n".join(f"{one(s)} x {i} = {one(s) * i}" for i in range(1, 10)), tests=6)

add("TONG_BINH_PHUONG", "Tổng bình phương", "Vòng lặp", "easy",
    "Cho n. Tính 1² + 2² + ... + n².",
    "Một số nguyên n (1 ≤ n ≤ 10^6).", "Tổng bình phương.",
    [("3", "14")],
    lambda r: str(rnd_int(r,1,10**5)),
    lambda s: str(sum(i * i for i in range(1, one(s) + 1))))

add("CAP_SO", "Cặp số cộng", "Vòng lặp", "medium",
    "Cho n. Đếm cặp (a, b) nguyên dương có a + b = n và a ≤ b.",
    "Một số nguyên n (2 ≤ n ≤ 10^9).", "Số cặp.",
    [("5", "2")],
    lambda r: str(rnd_int(r,2,10**6)),
    lambda s: str(one(s) // 2))

add("MOD_POW", "Luỹ thừa modulo", "Vòng lặp", "medium",
    "Tính a^b mod 1000000007.",
    "Một dòng gồm a, b (1 ≤ a ≤ 10^9, 0 ≤ b ≤ 10^9).", "a^b mod 1000000007.",
    [("2 10", "1024")],
    lambda r: f"{rnd_int(r,1,10**6)} {rnd_int(r,0,10**6)}",
    lambda s: str(pow(*ints(s), 1000000007)))

add("TONG_DEN_N2", "Tổng lập phương", "Vòng lặp", "medium",
    "Cho n. Tính 1³ + 2³ + ... + n³.",
    "Một số nguyên n (1 ≤ n ≤ 10^6).", "Tổng lập phương.",
    [("3", "36")],
    lambda r: str(rnd_int(r,1,10**5)),
    lambda s: str(sum(i ** 3 for i in range(1, one(s) + 1))))


# =====================================================================
# MẢNG
# =====================================================================
add("TONGDAY", "Tổng dãy số", "Mảng", "easy",
    "Cho dãy n số nguyên. Tính tổng.",
    "Dòng 1: n.\nDòng 2: n số nguyên (|a_i| ≤ 10^9).", "Tổng của dãy.",
    [("5\n1 2 3 4 5", "15")],
    int_list_case((1, 1000), -10**9, 10**9),
    lambda s: str(sum(ints(split_lines(s)[1]))))

add("MAXDAY", "Giá trị lớn nhất", "Mảng", "easy",
    "Cho dãy n số nguyên. Tìm giá trị lớn nhất.",
    "Dòng 1: n.\nDòng 2: n số nguyên.", "Giá trị lớn nhất.",
    [("5\n3 1 9 2 7", "9")],
    int_list_case((1, 1000), -10**9, 10**9),
    lambda s: str(max(ints(split_lines(s)[1]))))

add("MINDAY", "Giá trị nhỏ nhất", "Mảng", "easy",
    "Cho dãy n số nguyên. Tìm giá trị nhỏ nhất.",
    "Dòng 1: n.\nDòng 2: n số nguyên.", "Giá trị nhỏ nhất.",
    [("4\n5 -2 8 1", "-2")],
    int_list_case((1, 1000), -10**9, 10**9),
    lambda s: str(min(ints(split_lines(s)[1]))))

add("TONGCHAN", "Tổng các số chẵn", "Mảng", "easy",
    "Cho dãy n số nguyên. Tính tổng các phần tử chẵn.",
    "Dòng 1: n.\nDòng 2: n số nguyên.", "Tổng các phần tử chẵn.",
    [("5\n1 2 3 4 5", "6")],
    int_list_case((1, 1000), 0, 1000),
    lambda s: str(sum(v for v in ints(split_lines(s)[1]) if v % 2 == 0)))

add("DEMAM", "Đếm số âm", "Mảng", "easy",
    "Cho dãy n số nguyên. Đếm số phần tử âm.",
    "Dòng 1: n.\nDòng 2: n số nguyên.", "Số phần tử âm.",
    [("5\n-1 2 -3 4 0", "2")],
    int_list_case((1, 1000), -100, 100),
    lambda s: str(sum(1 for v in ints(split_lines(s)[1]) if v < 0)))

add("DAONGUOC", "Đảo ngược dãy", "Mảng", "easy",
    "Cho dãy n số nguyên. In dãy ngược lại.",
    "Dòng 1: n.\nDòng 2: n số nguyên.", "Dãy đảo ngược.",
    [("3\n1 2 3", "3 2 1")],
    int_list_case((1, 500), 1, 100),
    lambda s: " ".join(reversed(split_lines(s)[1].split())))

add("SAPXEPDAY", "Sắp xếp tăng dần", "Mảng", "easy",
    "Cho dãy n số nguyên. Sắp xếp tăng dần.",
    "Dòng 1: n.\nDòng 2: n số nguyên.", "Dãy đã sắp xếp.",
    [("5\n4 2 5 1 3", "1 2 3 4 5")],
    int_list_case((1, 1000), -1000, 1000),
    lambda s: " ".join(map(str, sorted(ints(split_lines(s)[1])))))

add("TIMKIEM", "Đếm số lần xuất hiện", "Mảng", "easy",
    "Cho dãy n số nguyên và x. Đếm số lần x xuất hiện.",
    "Dòng 1: n và x.\nDòng 2: n số nguyên.", "Số lần xuất hiện của x.",
    [("5 3\n1 3 3 4 3", "3")],
    lambda r: (lambda n: f"{n} {rnd_int(r,1,50)}\n{rnd_seq(r,n,1,50)}")(rnd_int(r,1,500)),
    lambda s: (lambda p: str(ints(p[1]).count(int(p[0].split()[1]))))(split_lines(s)))

add("MAX2", "Hai giá trị lớn nhất", "Mảng", "medium",
    "Cho dãy n số nguyên (n ≥ 2). In hai giá trị lớn nhất giảm dần.",
    "Dòng 1: n.\nDòng 2: n số nguyên.", "Hai số lớn nhất.",
    [("5\n3 9 1 9 2", "9 9")],
    int_list_case((2, 500), 1, 100),
    lambda s: " ".join(map(str, sorted(ints(split_lines(s)[1]), reverse=True)[:2])))

add("TRUNGVI", "Trung vị", "Mảng", "medium",
    "Cho dãy n số nguyên với n lẻ. In trung vị.",
    "Dòng 1: n (lẻ).\nDòng 2: n số nguyên.", "Trung vị.",
    [("5\n5 1 3 2 4", "3")],
    lambda r: (lambda n: f"{n}\n{rnd_seq(r,n,1,1000)}")(rnd_int(r,1,100) * 2 + 1),
    lambda s: (lambda a: str(sorted(a)[len(a) // 2]))(ints(split_lines(s)[1])))

add("PREFIXSUM", "Tổng đoạn con", "Mảng", "medium",
    "Cho dãy và q truy vấn (l, r). In tổng a[l..r] (1-based).",
    "Dòng 1: n và q.\nDòng 2: n số nguyên.\nq dòng: l r (1 ≤ l ≤ r ≤ n).",
    "Mỗi truy vấn in tổng một dòng.",
    [("5 2\n1 2 3 4 5\n1 3\n2 5", "6\n14")],
    lambda r: (lambda n, q: f"{n} {q}\n{rnd_seq(r,n,-1000,1000)}\n" +
               "\n".join((lambda l: f"{l} {rnd_int(r,l,n)}")(rnd_int(r,1,n)) for _ in range(q)))(
        rnd_int(r,1,300), rnd_int(r,1,50)),
    lambda s: (lambda lines: (lambda arr: "\n".join(
        str(sum(arr[l-1:rr])) for l, rr in (map(int, x.split()) for x in lines[2:])))(
        ints(lines[1])))(split_lines(s)))

add("DEMCAP", "Đếm cặp bằng nhau", "Mảng", "medium",
    "Cho dãy n số nguyên (0 ≤ a_i ≤ 100). Đếm cặp i < j với a[i] = a[j].",
    "Dòng 1: n.\nDòng 2: n số nguyên.", "Số cặp bằng nhau.",
    [("4\n1 2 1 1", "3")],
    int_list_case((1, 300), 0, 10),
    lambda s: (lambda arr: str(sum(c * (c - 1) // 2 for c in Counter(arr).values())))(
        ints(split_lines(s)[1])))

add("LIENKE", "Cặp liên tiếp khác nhau", "Mảng", "easy",
    "Cho dãy n số nguyên. Đếm số vị trí i mà a[i] khác a[i+1].",
    "Dòng 1: n.\nDòng 2: n số nguyên.", "Số cặp liên tiếp khác nhau.",
    [("5\n1 2 2 3 3", "2")],
    int_list_case((2, 500), 1, 4),
    lambda s: (lambda a: str(sum(1 for i in range(len(a) - 1) if a[i] != a[i + 1])))(
        ints(split_lines(s)[1])))

add("XOA0", "Bỏ số 0", "Mảng", "easy",
    "Cho dãy. In lại dãy sau khi bỏ các phần tử bằng 0.",
    "Dòng 1: n.\nDòng 2: n số nguyên.", "Dãy sau khi bỏ số 0.",
    [("5\n0 1 0 2 0", "1 2")],
    int_list_case((1, 500), 0, 3),
    lambda s: " ".join(str(v) for v in ints(split_lines(s)[1]) if v != 0))

add("TONGTIENTO", "Tổng tiền tố", "Mảng", "medium",
    "Cho dãy n số nguyên. In dãy tổng tiền tố b[i] = a[1] + ... + a[i].",
    "Dòng 1: n.\nDòng 2: n số nguyên.", "Dãy tổng tiền tố.",
    [("4\n1 2 3 4", "1 3 6 10")],
    int_list_case((1, 500), -100, 100),
    lambda s: " ".join(map(str, __import__("itertools").accumulate(ints(split_lines(s)[1])))))

add("DICHUYEN", "Dịch trái k vị trí", "Mảng", "medium",
    "Cho dãy n số nguyên và k. Dịch trái k vị trí.",
    "Dòng 1: n và k (0 ≤ k ≤ 10^9).\nDòng 2: n số nguyên.", "Dãy sau khi dịch.",
    [("5 2\n1 2 3 4 5", "3 4 5 1 2")],
    lambda r: (lambda n: f"{n} {rnd_int(r,0,10**9)}\n{rnd_seq(r,n,1,100)}")(rnd_int(r,1,300)),
    lambda s: (lambda lines: (lambda arr, k: " ".join(map(str, arr[k % len(arr):] + arr[:k % len(arr)])))(
        ints(lines[1]), int(lines[0].split()[1])))(split_lines(s)))

add("SOKHACNHAU", "Đếm giá trị khác nhau", "Mảng", "easy",
    "Cho dãy n số nguyên. Đếm số giá trị phân biệt.",
    "Dòng 1: n.\nDòng 2: n số nguyên.", "Số giá trị phân biệt.",
    [("5\n1 2 2 3 3", "3")],
    int_list_case((1, 500), 1, 50),
    lambda s: str(len(set(ints(split_lines(s)[1])))))

add("LON_HON_PHAI", "Lớn hơn mọi phần tử bên phải", "Mảng", "hard",
    "Cho dãy. In các phần tử lớn hơn mọi phần tử đứng sau nó, theo thứ tự xuất hiện.",
    "Dòng 1: n.\nDòng 2: n số nguyên.", "Các phần tử thỏa mãn.",
    [("5\n5 3 4 1 2", "5 4 2")],
    int_list_case((1, 400), 1, 1000),
    lambda s: (lambda arr: " ".join(str(arr[i]) for i in range(len(arr))
                                    if i == len(arr) - 1 or arr[i] > max(arr[i + 1:])))(
        ints(split_lines(s)[1])))

add("CONG_DAI", "Đoạn con tăng dài nhất", "Mảng", "medium",
    "Cho dãy. In độ dài đoạn con liên tiếp tăng dài nhất (a[i] < a[i+1]).",
    "Dòng 1: n.\nDòng 2: n số nguyên.", "Độ dài lớn nhất.",
    [("6\n1 2 2 3 4 1", "3")],
    int_list_case((1, 500), 1, 20),
    lambda s: (lambda a: str(max(
        reduce(lambda acc, i: acc[:-1] + [acc[-1] + 1 if a[i] > a[i - 1] else 1],
               range(1, len(a)), [1] + [0] * (len(a) - 1)))))(ints(split_lines(s)[1])))

add("XOA_TRUNG", "Xoá phần tử trùng liên tiếp", "Mảng", "easy",
    "Cho dãy. In lại dãy sau khi xoá các phần tử trùng liền kề.",
    "Dòng 1: n.\nDòng 2: n số nguyên.", "Dãy sau khi xoá.",
    [("6\n1 1 2 2 2 3", "1 2 3")],
    int_list_case((1, 500), 1, 4),
    lambda s: " ".join(map(str, reduce(
        lambda acc, v: acc + ([v] if not acc or acc[-1] != v else []), ints(split_lines(s)[1]), []))))

add("CHUYENVI", "Hoán vị kế tiếp", "Mảng", "hard",
    'Cho hoán vị của 1..n. In hoán vị kế tiếp theo từ điển, hoặc "KHONG" nếu đã cuối.',
    "Dòng 1: n.\nDòng 2: hoán vị của 1..n.", "Hoán vị kế tiếp hoặc KHONG.",
    [("3\n1 2 3", "1 3 2"), ("3\n3 2 1", "KHONG")],
    lambda r: (lambda n, p: f"{n}\n{' '.join(map(str, p))}")(
        n := rnd_int(r,1,7), r.sample(list(range(1, n + 1)), n)),
    lambda s: (lambda arr: (lambda nxt: "KHONG" if nxt is None else " ".join(map(str, nxt)))(
        next_permutation(arr)))(ints(split_lines(s)[1])))

add("DEM_DOAN_CON", "Đếm đoạn con có tổng dương", "Mảng", "hard",
    "Cho dãy n số nguyên. Đếm số đoạn con liên tiếp có tổng dương.",
    "Dòng 1: n (1 ≤ n ≤ 200).\nDòng 2: n số nguyên (|a_i| ≤ 100).", "Số đoạn con có tổng > 0.",
    [("3\n1 -1 1", "3")],
    int_list_case((1, 150), -20, 20),
    lambda s: (lambda a: str(sum(1 for i in range(len(a)) for j in range(i, len(a))
                                  if sum(a[i:j+1]) > 0)))(ints(split_lines(s)[1])))


# =====================================================================
# XÂU
# =====================================================================
add("DEMKYTU", "Độ dài xâu", "Xâu", "easy",
    "Cho xâu s (không chứa dấu cách). In độ dài.",
    "Một dòng chứa s (1 ≤ |s| ≤ 10^5).", "Độ dài của s.",
    [("hello", "5")],
    lambda r: "".join(r.choice("abcdefghij") for _ in range(rnd_int(r,1,100))),
    lambda s: str(len(s.strip())))

add("DAOXAU", "Đảo ngược xâu", "Xâu", "easy",
    "Cho xâu s. In xâu đảo ngược.",
    "Một dòng chứa s.", "Xâu đảo ngược.",
    [("abcde", "edcba")],
    lambda r: "".join(r.choice("abcxyz") for _ in range(rnd_int(r,1,100))),
    lambda s: s.strip()[::-1])

add("DEMNGUYENAM", "Đếm nguyên âm", "Xâu", "easy",
    "Cho xâu chữ thường. Đếm số nguyên âm (a, e, i, o, u).",
    "Một dòng chứa s.", "Số nguyên âm.",
    [("hello", "2")],
    lambda r: "".join(r.choice("abcdefghijklmnopqrstuvwxyz") for _ in range(rnd_int(r,1,200))),
    lambda s: str(sum(1 for c in s.strip() if c in "aeiou")))

add("PALINDROME", "Xâu đối xứng", "Xâu", "easy",
    'Cho s. In "CO" nếu là palindrome, ngược lại "KHONG".',
    "Một dòng chứa s.", "CO hoặc KHONG.",
    [("radar", "CO"), ("abc", "KHONG")],
    lambda r: (lambda w: w if r.random() < .5 else w[::-1])(
        "".join(r.choice("abcde") for _ in range(rnd_int(r,1,30)))),
    lambda s: "CO" if s.strip() == s.strip()[::-1] else "KHONG")

add("CHUHOA", "Chuyển chữ hoa", "Xâu", "easy",
    "Cho s. In dạng chữ hoa.",
    "Một dòng chứa s.", "Xâu viết hoa.",
    [("hello", "HELLO")],
    lambda r: "".join(r.choice("abcdefxyz") for _ in range(rnd_int(r,1,100))),
    lambda s: s.strip().upper())

add("DEMTU", "Đếm số từ", "Xâu", "easy",
    "Cho dòng văn bản, từ cách nhau bởi khoảng trắng. Đếm số từ.",
    "Một dòng văn bản.", "Số từ.",
    [("hoc lap trinh python", "4")],
    lambda r: " ".join("w" * rnd_int(r,1,6) for _ in range(rnd_int(r,1,30))),
    lambda s: str(len(s.split())))

add("TANSUAT", "Ký tự xuất hiện nhiều nhất", "Xâu", "medium",
    "Cho xâu chữ thường. In ký tự xuất hiện nhiều nhất và số lần.\n"
    "Cùng tần suất thì chọn ký tự nhỏ hơn.",
    "Một dòng chứa s.", "Ký tự và số lần.",
    [("aabbbcc", "b 3")],
    lambda r: "".join(r.choice("abcde") for _ in range(rnd_int(r,1,200))),
    lambda s: (lambda c: f"{min((-v, k) for k, v in c.items())[1]} {max(c.values())}")(
        Counter(s.strip())))

add("CHUANHOA", "Chuẩn hoá khoảng trắng", "Xâu", "easy",
    "Xoá khoảng trắng đầu/cuối và thu gọn khoảng trắng liền nhau thành một.",
    "Một dòng văn bản.", "Dòng đã chuẩn hoá.",
    [("  hoc   lap  trinh  ", "hoc lap trinh")],
    lambda r: "  " + "   ".join("w" * rnd_int(r,1,4) for _ in range(rnd_int(r,1,10))) + "  ",
    lambda s: " ".join(s.split()))

add("XAU_CON", "Kiểm tra xâu con", "Xâu", "easy",
    'Cho hai xâu a, b. In "CO" nếu b là xâu con của a, ngược lại "KHONG".',
    "Dòng 1: a.\nDòng 2: b.", "CO hoặc KHONG.",
    [("abcdef\ncde", "CO")],
    lambda r: (lambda base: f"{base}\n{base[rnd_int(r,0,len(base)-3):][:3] if r.random() < .6 else 'zz'}")(
        "".join(r.choice("abcd") for _ in range(rnd_int(r,6,20)))),
    lambda s: (lambda p: "CO" if p[-1] in p[0] else "KHONG")(split_lines(s)))

add("VITRI_XAU_CON", "Vị trí xâu con", "Xâu", "medium",
    "Cho a, b. In vị trí (1-based) lần xuất hiện đầu của b trong a, hoặc -1.",
    "Dòng 1: a.\nDòng 2: b.", "Vị trí hoặc -1.",
    [("abcabc\nbc", "2")],
    lambda r: (lambda base: f"{base}\n{base[rnd_int(r,0,len(base)-3):][:3]}")(
        "".join(r.choice("ab") for _ in range(rnd_int(r,6,20)))),
    lambda s: (lambda p: str(p[0].find(p[1]) + 1 if p[1] in p[0] else -1))(split_lines(s)))

add("SO_SANH_HOA", "So sánh không phân biệt hoa thường", "Xâu", "easy",
    'Cho a, b. In "BANG" nếu bằng nhau bỏ qua hoa/thường, ngược lại "KHAC".',
    "Dòng 1: a.\nDòng 2: b.", "BANG hoặc KHAC.",
    [("Hello\nhello", "BANG")],
    lambda r: (lambda w: f"{w}\n{w.upper() if r.random() < .5 else w}")(
        "".join(r.choice("abcXYZ") for _ in range(rnd_int(r,1,20)))),
    lambda s: (lambda p: "BANG" if p[0].lower() == p[1].lower() else "KHAC")(split_lines(s)))

add("TONG_SO_TRONG_XAU", "Tổng chữ số trong xâu", "Xâu", "medium",
    "Cho xâu có chữ cái và chữ số. Tính tổng các chữ số.",
    "Một dòng chứa s.", "Tổng các chữ số.",
    [("a1b2c3", "6")],
    lambda r: "".join(r.choice("abc0123456789") for _ in range(rnd_int(r,1,100))),
    lambda s: str(sum(int(c) for c in s.strip() if c.isdigit())))

add("NEN_XAU", "Nén xâu", "Xâu", "medium",
    "Nén: gộp ký tự liền nhau giống nhau thành <ký tự><số lần>. Ví dụ aabccc → a2b1c3.",
    "Một dòng chứa s (chữ thường).", "Xâu đã nén.",
    [("aabccc", "a2b1c3")],
    lambda r: "".join(r.choice("abc") * rnd_int(r,1,4) for _ in range(rnd_int(r,1,10))),
    lambda s: compress(s.strip()))

add("HOANVI_XAU", "Hoán vị xâu", "Xâu", "medium",
    'Cho a, b cùng độ dài. In "CO" nếu b là hoán vị của a, ngược lại "KHONG".',
    "Dòng 1: a.\nDòng 2: b.", "CO hoặc KHONG.",
    [("abc\ncba", "CO")],
    lambda r: (lambda w: f"{w}\n{''.join(r.sample(list(w), len(w))) if r.random() < .6 else 'z' + w[1:]}")(
        "".join(r.choice("abcde") for _ in range(rnd_int(r,2,10)))),
    lambda s: (lambda p: "CO" if sorted(p[0]) == sorted(p[1]) else "KHONG")(split_lines(s)))

add("XAU_LON_NHAT", "Xâu lớn nhất từ điển", "Xâu", "easy",
    "Cho n xâu. In xâu lớn nhất theo thứ tự từ điển.",
    "Dòng 1: n.\nDòng 2: n xâu cách nhau bởi dấu cách.", "Xâu lớn nhất.",
    [("3\nabc xyz abd", "xyz")],
    lambda r: (lambda n: f"{n}\n" + " ".join(
        "".join(r.choice("abcde") for _ in range(rnd_int(r,1,5))) for _ in range(n)))(rnd_int(r,1,30)),
    lambda s: max(split_lines(s)[1].split()))

add("TU_DAI_NHAT", "Từ dài nhất", "Xâu", "easy",
    "Cho dòng văn bản. In từ dài nhất (cùng độ dài thì lấy từ đầu tiên).",
    "Một dòng văn bản.", "Từ dài nhất.",
    [("hoc lap trinh python", "trinh")],
    lambda r: " ".join("w" * rnd_int(r,1,8) for _ in range(rnd_int(r,1,15))),
    lambda s: max(s.split(), key=len))

add("CHENH_LECH", "Đếm vị trí khác nhau", "Xâu", "easy",
    "Cho a, b cùng độ dài. Đếm số vị trí khác nhau.",
    "Dòng 1: a.\nDòng 2: b.", "Số vị trí khác.",
    [("abc\naxc", "1")],
    lambda r: (lambda w: f"{w}\n{''.join(c if r.random() < .6 else r.choice('abc') for c in w)}")(
        "".join(r.choice("abc") for _ in range(rnd_int(r,1,30)))),
    lambda s: (lambda p: str(sum(1 for x, y in zip(p[0], p[1]) if x != y)))(split_lines(s)))

add("TONG_CHUSO_1", "Rút gọn về một chữ số", "Xâu", "medium",
    "Cho n. Lặp tính tổng các chữ số đến khi còn một chữ số.",
    "Một số nguyên n (1 ≤ n ≤ 10^18).", "Chữ số cuối cùng.",
    [("9875", "2")],
    lambda r: str(rnd_int(r,1,10**18)),
    lambda s: str(0 if one(s) == 0 else 9 if one(s) % 9 == 0 else one(s) % 9))

add("DEM_TU_KHAC", "Đếm từ khác nhau", "Xâu", "medium",
    "Cho dòng văn bản chữ thường. Đếm số từ khác nhau (phân biệt).",
    "Một dòng văn bản.", "Số từ phân biệt.",
    [("hoc lap trinh hoc", "3")],
    lambda r: " ".join(r.choice(["hoc","lap","trinh","python","code"]) for _ in range(rnd_int(r,1,30))),
    lambda s: str(len(set(s.split()))))


# =====================================================================
# SẮP XẾP & TÌM KIẾM
# =====================================================================
add("SELECTION_SWAPS", "Sắp xếp chọn - đếm hoán đổi", "Sắp xếp", "medium",
    "Cho dãy. Đếm số phép hoán đổi của selection sort khi sắp xếp tăng dần.",
    "Dòng 1: n (1 ≤ n ≤ 1000).\nDòng 2: n số nguyên.", "Số phép hoán đổi.",
    [("5\n4 2 5 1 3", "3")],
    int_list_case((1, 200), 1, 50),
    lambda s: (lambda a: str(sum(1 for i in range(len(a))
                                  if min(range(i, len(a)), key=lambda k: a[k]) != i)))(
        ints(split_lines(s)[1])))

add("BUBBLE_CMP", "Sắp xếp nổi bọt - đếm so sánh", "Sắp xếp", "medium",
    "Cho dãy n số nguyên. Đếm số phép so sánh của bubble sort.",
    "Dòng 1: n (1 ≤ n ≤ 300).\nDòng 2: n số nguyên.", "Số phép so sánh.",
    [("4\n3 1 2 4", "6")],
    int_list_case((2, 40), 1, 20),
    lambda s: str(int(s.split()[0]) * (int(s.split()[0]) - 1) // 2))

add("TIMKIEM_NHIPHAN", "Tìm kiếm nhị phân", "Tìm kiếm", "medium",
    "Cho dãy tăng dần và x. In vị trí (1-based) của x, hoặc -1.",
    "Dòng 1: n và x.\nDòng 2: n số nguyên tăng dần.", "Vị trí của x hoặc -1.",
    [("5 3\n1 2 3 4 5", "3")],
    lambda r: (lambda n, x: f"{n} {x}\n" + " ".join(
        map(str, sorted(rnd_int(r,1,1000) for _ in range(n)))))(rnd_int(r,1,500), rnd_int(r,1,1000)),
    lambda s: (lambda p: (lambda arr, x: str(arr.index(x) + 1 if x in arr else -1))(
        ints(p[1]), int(p[0].split()[1])))(split_lines(s)))

add("CAP_TONG_K", "Đếm cặp tổng bằng k", "Sắp xếp", "hard",
    "Cho dãy và k. Đếm cặp i < j với a[i] + a[j] = k.",
    "Dòng 1: n và k.\nDòng 2: n số nguyên.", "Số cặp.",
    [("4 5\n1 4 2 3", "2")],
    lambda r: (lambda n: f"{n} {rnd_int(r,2,50)}\n{rnd_seq(r,n,1,50)}")(rnd_int(r,2,300)),
    lambda s: (lambda p: (lambda a, k: str(sum(1 for i in range(len(a))
                                                for j in range(i + 1, len(a)) if a[i] + a[j] == k)))(
        ints(p[1]), int(p[0].split()[1])))(split_lines(s)))

add("SAPXEP_TANSUAT", "Sắp xếp theo tần suất", "Sắp xếp", "hard",
    "Sắp xếp giảm dần theo tần suất; cùng tần suất thì số nhỏ đứng trước.",
    "Dòng 1: n.\nDòng 2: n số nguyên.", "Dãy sau khi sắp xếp.",
    [("5\n4 4 1 1 2", "1 1 4 4 2")],
    int_list_case((1, 200), 1, 5),
    lambda s: (lambda a: " ".join(map(str, sorted(a, key=lambda v: (-a.count(v), v)))))(
        ints(split_lines(s)[1])))

add("CHAN_TRUOC_LE", "Chẵn trước lẻ sau", "Sắp xếp", "medium",
    "Sắp xếp chẵn tăng dần trước, lẻ tăng dần sau.",
    "Dòng 1: n.\nDòng 2: n số nguyên.", "Dãy sau khi sắp xếp.",
    [("5\n3 2 1 4 5", "2 4 1 3 5")],
    int_list_case((1, 200), 0, 50),
    lambda s: (lambda a: " ".join(map(str, sorted(v for v in a if v % 2 == 0) +
                                            sorted(v for v in a if v % 2))))(ints(split_lines(s)[1])))

add("NHO_THU_K", "Phần tử nhỏ thứ k", "Sắp xếp", "medium",
    "Cho dãy và k. In phần tử nhỏ thứ k (tính cả trùng lặp).",
    "Dòng 1: n và k (1 ≤ k ≤ n).\nDòng 2: n số nguyên.", "Giá trị cần tìm.",
    [("5 2\n5 1 3 2 4", "2")],
    lambda r: (lambda n: f"{n} {rnd_int(r,1,n)}\n{rnd_seq(r,n,1,1000)}")(rnd_int(r,1,200)),
    lambda s: (lambda p: str(sorted(ints(p[1]))[int(p[0].split()[1]) - 1]))(split_lines(s)))

add("TRUNGVI_GHEP", "Trung vị hai dãy gộp", "Sắp xếp", "hard",
    "Cho a (n phần tử) và b (m phần tử), n + m lẻ. In trung vị dãy gộp.",
    "Dòng 1: n và m.\nDòng 2: n số nguyên.\nDòng 3: m số nguyên.", "Trung vị.",
    [("3 2\n1 3 5\n2 4", "3")],
    lambda r: (lambda n: (lambda m: f"{n} {m}\n{rnd_seq(r,n,1,100)}\n{rnd_seq(r,m,1,100)}")(
        (rnd_int(r,1,25) * 2) + (0 if n % 2 else 1)))(rnd_int(r,1,50)),
    lambda s: (lambda p: (lambda merged: str(merged[len(merged) // 2]))(
        sorted(ints(p[1]) + ints(p[2]))))(split_lines(s)))


# =====================================================================
# SỐ HỌC
# =====================================================================
add("SNT", "Kiểm tra số nguyên tố", "Số học", "medium",
    'In "CO" nếu n nguyên tố, ngược lại "KHONG".',
    "Một số nguyên n (1 ≤ n ≤ 10^12).", "CO hoặc KHONG.",
    [("7", "CO"), ("9", "KHONG"), ("1", "KHONG")],
    lambda r: str(r.choice([2,3,5,7,11,97,101,1009,7919]) if r.random() < .4 else rnd_int(r,1,10**6)),
    lambda s: "CO" if is_prime(one(s)) else "KHONG")

add("LIETKE_SNT", "Liệt kê số nguyên tố", "Số học", "medium",
    "Cho n. In các số nguyên tố ≤ n.",
    "Một số nguyên n (2 ≤ n ≤ 10^6).", "Các số nguyên tố ≤ n.",
    [("10", "2 3 5 7")],
    lambda r: str(rnd_int(r,2,20000)),
    lambda s: (lambda flags: " ".join(str(i) for i in range(2, one(s) + 1) if flags[i]))(
        sieve(one(s))))

add("PHANTICH", "Phân tích thừa số nguyên tố", "Số học", "medium",
    "Cho n > 1. In các thừa số nguyên tố tăng dần.",
    "Một số nguyên n (2 ≤ n ≤ 10^12).", "Các thừa số nguyên tố.",
    [("12", "2 2 3")],
    lambda r: str((lambda p: p * rnd_int(r,1,2))(r.choice([2,3,5,7,11,13]))),
    lambda s: (lambda n: (lambda: (lambda f, x, d: (
        [ (f.append(d), None)[1] for _ in [] ]) and f)([], n, 2))() if False else None)(0) if False else
               (lambda n: (lambda factors: " ".join(map(str, factors)))(factorize(n)))(one(s)))

add("DEM_DIVISOR_LE", "Đếm ước lẻ", "Số học", "medium",
    "Cho n. Đếm số ước dương là số lẻ của n.",
    "Một số nguyên n (1 ≤ n ≤ 10^9).", "Số ước lẻ.",
    [("12", "2")],
    lambda r: str(rnd_int(r,1,10**5)),
    lambda s: str(len([d for d in divisors(one(s)) if d % 2 == 1])))

add("TONG_SNT_DOAN", "Tổng số nguyên tố trong đoạn", "Số học", "hard",
    "Cho l, r. Tính tổng các số nguyên tố trong [l, r].",
    "Một dòng gồm l, r (1 ≤ l ≤ r ≤ 10^6).", "Tổng các số nguyên tố.",
    [("1 10", "17")],
    lambda r: (lambda a: f"{a} {rnd_int(r,a,2000)}")(rnd_int(r,1,500)),
    lambda s: (lambda l, rr: (lambda flags: str(sum(i for i in range(l, rr + 1) if flags[i])))(
        sieve(rr)))(*ints(s)))

add("SODEP3", "Tổng chữ số chia hết cho 3", "Số học", "easy",
    'Cho n. In "CO" nếu tổng chữ số chia hết cho 3, ngược lại "KHONG".',
    "Một số nguyên n (1 ≤ n ≤ 10^18).", "CO hoặc KHONG.",
    [("123", "CO"), ("124", "KHONG")],
    lambda r: str(rnd_int(r,1,10**18)),
    lambda s: "CO" if sum(int(c) for c in s.strip()) % 3 == 0 else "KHONG")

add("BAC_THANG", "Bậc thang", "Số học", "medium",
    "Cầu thang n bậc, mỗi bước 1 hoặc 2 bậc. Đếm số cách lên hết, modulo 10^9+7.",
    "Một số nguyên n (1 ≤ n ≤ 10^6).", "Số cách modulo 10^9+7.",
    [("3", "3"), ("4", "5")],
    lambda r: str(rnd_int(r,1,5000)),
    lambda s: (lambda n: str(reduce(lambda ab, _: ((ab[1]), (ab[0] + ab[1]) % 1000000007),
                                    range(n), (1, 1))[0]))(one(s)))

add("CHIA_HET_15", "Chia hết cho 15", "Số học", "easy",
    "Cho n. Đếm các số trong [1, n] chia hết cho cả 3 và 5.",
    "Một số nguyên n (1 ≤ n ≤ 10^9).", "Số lượng.",
    [("30", "2")],
    lambda r: str(rnd_int(r,1,10**9)),
    lambda s: str(one(s) // 15))

add("TONG_UOC_CHAN", "Tổng ước chẵn", "Số học", "medium",
    "Cho n. Tính tổng các ước dương là số chẵn của n.",
    "Một số nguyên n (1 ≤ n ≤ 10^6).", "Tổng các ước chẵn.",
    [("12", "20")],
    lambda r: str(rnd_int(r,1,10**5)),
    lambda s: str(sum(d for d in divisors(one(s)) if d % 2 == 0)))

add("SO_MAY_MAN", "Số may mắn", "Số học", "medium",
    "Số may mắn chỉ gồm các chữ số 4 và 7. Cho n, đếm các số may mắn ≤ n.",
    "Một số nguyên n (1 ≤ n ≤ 10^9).", "Số lượng số may mắn ≤ n.",
    [("50", "2"), ("500", "6")],
    lambda r: str(rnd_int(r,1,10**6)),
    lambda s: str(len(lucky_numbers(one(s)))))

add("TICH_UOC", "Tích các ước", "Số học", "hard",
    "Cho n. Tính tích các ước dương của n, modulo 10^9+7.",
    "Một số nguyên n (1 ≤ n ≤ 10^6).", "Tích các ước mod 10^9+7.",
    [("12", "1728")],
    lambda r: str(rnd_int(r,1,10**4)),
    lambda s: str(reduce(lambda a, b: a * b % 1000000007, divisors(one(s)), 1)))


# =====================================================================
# QUY HOẠCH ĐỘNG
# =====================================================================
add("LIS", "Dãy con tăng dài nhất", "Quy hoạch động", "hard",
    "Cho dãy n số nguyên. Tìm độ dài dãy con tăng dài nhất (giữ thứ tự).",
    "Dòng 1: n (1 ≤ n ≤ 1000).\nDòng 2: n số nguyên.", "Độ dài LIS.",
    [("6\n1 3 2 4 3 5", "4")],
    int_list_case((1, 200), 1, 100),
    lambda s: str(lis_len(ints(split_lines(s)[1]))))

add("LNDS", "Dãy con không giảm dài nhất", "Quy hoạch động", "hard",
    "Cho dãy. Độ dài dãy con KHÔNG GIẢM dài nhất (giữ thứ tự).",
    "Dòng 1: n (1 ≤ n ≤ 1000).\nDòng 2: n số nguyên.", "Độ dài.",
    [("5\n1 2 2 3 1", "4")],
    int_list_case((1, 200), 1, 20),
    lambda s: str(lnds_len(ints(split_lines(s)[1]))))

add("BALO", "Cái túi 0/1", "Quy hoạch động", "hard",
    "Có n món, món i nặng w[i], giá trị v[i]. Túi chứa tối đa W. Mỗi món chọn tối đa 1 lần.\n"
    "Tính tổng giá trị lớn nhất.",
    "Dòng 1: n và W (n ≤ 100, W ≤ 1000).\nDòng 2: n số nguyên w[i].\nDòng 3: n số nguyên v[i].",
    "Giá trị lớn nhất.",
    [("3 5\n2 3 4\n3 4 5", "7")],
    lambda r: (lambda n: f"{n} {rnd_int(r,5,80)}\n{rnd_seq(r,n,1,10)}\n{rnd_seq(r,n,1,20)}")(
        rnd_int(r,1,20)),
    knapsack_solution)

add("DOI_TIEN", "Đổi tiền ít đồng nhất", "Quy hoạch động", "hard",
    "Cho n loại tiền và số tiền S. Tìm số đồng tiền ít nhất để đổi đủ S (mỗi loại không giới hạn),\n"
    "in -1 nếu không đổi được.",
    "Dòng 1: n và S (n ≤ 100, S ≤ 10^4).\nDòng 2: n mệnh giá.",
    "Số đồng tiền ít nhất hoặc -1.",
    [("3 11\n1 5 6", "2")],
    lambda r: (lambda n: f"{n} {rnd_int(r,4,100)}\n{rnd_seq(r,n,1,10)}")(rnd_int(r,1,8)),
    min_coin_solution)

add("MAX_SUBARRAY", "Tổng đoạn con lớn nhất", "Quy hoạch động", "medium",
    "Cho dãy (có thể âm). Tìm tổng lớn nhất của đoạn con liên tiếp khác rỗng.",
    "Dòng 1: n (1 ≤ n ≤ 10^5).\nDòng 2: n số nguyên (|a_i| ≤ 10^9).", "Tổng lớn nhất.",
    [("5\n-2 1 -3 4 -1", "4")],
    int_list_case((1, 500), -100, 100),
    lambda s: str(max_subarray(ints(split_lines(s)[1]))))

add("DEM_DAY_CON_K", "Đếm dãy con tổng bằng k", "Quy hoạch động", "hard",
    "Cho dãy nguyên dương và k. Đếm dãy con (giữ thứ tự) có tổng bằng k, modulo 10^9+7.",
    "Dòng 1: n và k (n ≤ 100, k ≤ 1000).\nDòng 2: n số nguyên dương.", "Số dãy con mod 10^9+7.",
    [("3 3\n1 2 3", "2")],
    lambda r: (lambda n: f"{n} {rnd_int(r,1,30)}\n{rnd_seq(r,n,1,5)}")(rnd_int(r,1,30)),
    lambda s: (lambda p: str(subset_sum_count(ints(p[1]), int(p[0].split()[1]))))(split_lines(s)))

add("TAM_GIAC_SO", "Tam giác số", "Quy hoạch động", "hard",
    "Cho tam giác số n dòng. Từ đỉnh, mỗi bước xuống ô dưới-trái hoặc dưới-phải.\n"
    "Tìm tổng lớn nhất trên đường đi.",
    "Dòng 1: n.\nn dòng tiếp: dòng i có i số nguyên.", "Tổng lớn nhất.",
    [("3\n1\n2 3\n4 5 6", "10")],
    lambda r: (lambda n: f"{n}\n" + "\n".join(rnd_seq(r, i, 1, 50) for i in range(1, n + 1)))(
        rnd_int(r,1,12)),
    lambda s: str(triangle_best([ints(line) for line in split_lines(s)[1:]])))

add("DEM_CACH_DI", "Đếm đường đi trên lưới", "Quy hoạch động", "medium",
    "Lưới n × m, đi từ (1,1) tới (n,m) chỉ được sang phải hoặc xuống dưới.\n"
    "Đếm số đường đi, modulo 10^9+7.",
    "Một dòng gồm n, m (1 ≤ n, m ≤ 1000).", "Số đường đi mod 10^9+7.",
    [("2 3", "3")],
    lambda r: f"{rnd_int(r,1,50)} {rnd_int(r,1,50)}",
    lambda s: (lambda n, m: str(__import__("math").comb(n + m - 2, n - 1) % 1000000007))(*ints(s)))


# =====================================================================
# NGĂN XẾP / HÀNG ĐỢI
# =====================================================================
add("NGOAC_DUNG", "Kiểm tra ngoặc đúng", "Ngăn xếp", "medium",
    'Cho xâu chỉ gồm ( ) [ ] { }. In "CO" nếu dãy ngoặc hợp lệ, ngược lại "KHONG".',
    "Một dòng chứa xâu ngoặc (1 ≤ |s| ≤ 10^5).", "CO hoặc KHONG.",
    [("([]{})", "CO"), ("([)]", "KHONG")],
    lambda r: "".join(r.choice("()[]{}") for _ in range(rnd_int(r,1,40)))
              if r.random() < .4 else
              "".join(r.choice(["()","[]","{}","(",")","[","]","((","))"]) for _ in range(rnd_int(r,1,20))),
    lambda s: brackets_ok(s.strip()))

add("HANG_DOI", "Mô phỏng hàng đợi", "Hàng đợi", "medium",
    "q thao tác: \"1 x\" thêm x vào cuối; \"2\" lấy phần tử đầu và in ra (in -1 nếu rỗng).",
    "Dòng 1: q.\nq dòng: \"1 x\" hoặc \"2\".", "Mỗi thao tác loại 2 in một dòng.",
    [("5\n1 3\n1 5\n2\n2\n2", "3\n5\n-1")],
    lambda r: (lambda q: f"{q}\n" + "\n".join(
        f"1 {rnd_int(r,1,100)}" if r.random() < .6 else "2" for _ in range(q)))(rnd_int(r,1,30)),
    lambda s: simulate_queue(split_lines(s)[1:]))

add("DO_SAU_NGOAC", "Độ sâu ngoặc lớn nhất", "Ngăn xếp", "medium",
    "Cho xâu ngoặc tròn hợp lệ. In độ sâu lồng nhau lớn nhất.",
    "Một dòng chứa xâu ngoặc tròn hợp lệ (2 ≤ |s| ≤ 10^5).", "Độ sâu lớn nhất.",
    [("(())", "2"), ("()()", "1")],
    lambda r: (lambda d: "(" * d + ")" * d)(rnd_int(r, 1, 6)),
    lambda s: str(bracket_depth(s.strip())))

add("NGOAC_TRUOC", "Phần tử nhỏ hơn gần nhất bên trái", "Ngăn xếp", "hard",
    "Cho dãy n số nguyên. Với mỗi i, tìm phần tử gần nhất bên trái nhỏ hơn a[i].\n"
    "In -1 nếu không có.",
    "Dòng 1: n (1 ≤ n ≤ 10^5).\nDòng 2: n số nguyên.", "n giá trị cách nhau bởi dấu cách.",
    [("5\n3 1 4 1 5", "-1 -1 1 1 1")],
    int_list_case((1, 300), 1, 100),
    lambda s: nearest_smaller_left(ints(split_lines(s)[1])))


# =====================================================================
# ĐỒ THỊ
# =====================================================================
add("DEM_TP_LIEN_THONG", "Đếm thành phần liên thông", "Đồ thị", "hard",
    "Cho đồ thị vô hướng n đỉnh, m cạnh. Đếm số thành phần liên thông.",
    "Dòng 1: n và m.\nm dòng: u v (1 ≤ u, v ≤ n).", "Số thành phần liên thông.",
    [("5 3\n1 2\n2 3\n4 5", "2")],
    lambda r: (lambda n, m: f"{n} {m}\n" + "\n".join(
        f"{rnd_int(r,1,n)} {rnd_int(r,1,n)}" for _ in range(m)))(rnd_int(r,1,30), rnd_int(r,0,40)),
    lambda s: str(count_components(split_lines(s))))

add("BFS_KHOANG_CACH", "Khoảng cách ngắn nhất", "Đồ thị", "hard",
    "Cho đồ thị vô hướng n đỉnh, m cạnh và hai đỉnh s, t.\n"
    "In khoảng cách ngắn nhất (số cạnh) từ s tới t, hoặc -1 nếu không đi được.",
    "Dòng 1: n và m.\nm dòng: u v.\nDòng cuối: s t.", "Khoảng cách hoặc -1.",
    [("4 3\n1 2\n2 3\n3 4\n1 4", "3")],
    lambda r: (lambda n, m: f"{n} {m}\n" + "\n".join(
        f"{rnd_int(r,1,n)} {rnd_int(r,1,n)}" for _ in range(m)) +
               f"\n{rnd_int(r,1,n)} {rnd_int(r,1,n)}")(rnd_int(r,2,20), rnd_int(r,1,30)),
    lambda s: str(bfs_distance(split_lines(s))))

add("BAC_DO_THI", "Bậc của đỉnh", "Đồ thị", "medium",
    "Cho đồ thị vô hướng n đỉnh, m cạnh. In bậc của từng đỉnh (1..n), cách nhau bởi dấu cách.\n"
    "Cạnh trùng được tính một lần.",
    "Dòng 1: n và m.\nm dòng: u v.", "n số là bậc của các đỉnh.",
    [("3 2\n1 2\n2 3", "1 2 1")],
    lambda r: (lambda n, m: f"{n} {m}\n" + "\n".join(
        f"{rnd_int(r,1,n)} {rnd_int(r,1,n)}" for _ in range(m)))(rnd_int(r,1,20), rnd_int(r,0,25)),
    lambda s: degrees_line(split_lines(s)))


# =====================================================================
# TỔNG HỢP
# =====================================================================
add("TONG_DAY_DOI_XUNG", "Dãy đối xứng", "Mảng", "easy",
    'Cho dãy n số nguyên. In "CO" nếu dãy đối xứng (palindrome), ngược lại "KHONG".',
    "Dòng 1: n.\nDòng 2: n số nguyên.", "CO hoặc KHONG.",
    [("5\n1 2 3 2 1", "CO")],
    lambda r: (lambda n, a: f"{n}\n{' '.join(map(str, a))}")(
        n := rnd_int(r,1,50),
        (lambda h: h + ([rnd_int(r,1,9)] if n % 2 else []) + h[::-1])(
            [rnd_int(r,1,9) for _ in range(n // 2)]) if r.random() < .5
        else [rnd_int(r,1,9) for _ in range(n)]),
    lambda s: (lambda a: "CO" if a == a[::-1] else "KHONG")(ints(split_lines(s)[1])))

add("SAP_XEP_TEN", "Sắp xếp tên theo độ dài", "Xâu", "medium",
    "Cho n xâu (không chứa dấu cách). Sắp xếp tăng dần theo độ dài;\n"
    "cùng độ dài thì giữ nguyên thứ tự xuất hiện (sắp xếp ổn định).",
    "Dòng 1: n.\nDòng 2: n xâu cách nhau bởi dấu cách.", "Các xâu sau sắp xếp.",
    [("4\nab c def a", "c a ab def")],
    lambda r: (lambda n: f"{n}\n" + " ".join(
        "x" * rnd_int(r,1,6) for _ in range(n)))(rnd_int(r,1,30)),
    lambda s: " ".join(sorted(split_lines(s)[1].split(), key=len)))

add("TONG_2_DAY", "Tổng hai dãy", "Mảng", "easy",
    "Cho hai dãy cùng độ dài n. In dãy tổng từng phần tử.",
    "Dòng 1: n.\nDòng 2: dãy a.\nDòng 3: dãy b.", "Dãy tổng.",
    [("3\n1 2 3\n4 5 6", "5 7 9")],
    lambda r: (lambda n: f"{n}\n{rnd_seq(r,n,-100,100)}\n{rnd_seq(r,n,-100,100)}")(rnd_int(r,1,200)),
    lambda s: (lambda p: " ".join(str(x + y) for x, y in zip(ints(p[1]), ints(p[2]))))(split_lines(s)))


# ---------------------------------------------------------------- helpers dùng muộn
def factorize(n):
    out = []
    d = 2
    while d * d <= n:
        while n % d == 0:
            out.append(d)
            n //= d
        d += 1
    if n > 1:
        out.append(n)
    return out


def lucky_numbers(limit):
    out = []
    stack = [4, 7]
    while stack:
        value = stack.pop()
        if value > limit:
            continue
        out.append(value)
        if value * 10 + 4 <= limit:
            stack.append(value * 10 + 4)
        if value * 10 + 7 <= limit:
            stack.append(value * 10 + 7)
    return out


def simulate_queue(ops):
    queue = deque()
    out = []
    for op in ops:
        if op.strip() == "2":
            out.append(str(queue.popleft()) if queue else "-1")
        else:
            queue.append(int(op.split()[1]))
    return "\n".join(out)


def nearest_smaller_left(arr):
    stack = []
    out = []
    for value in arr:
        while stack and stack[-1] >= value:
            stack.pop()
        out.append(str(stack[-1]) if stack else "-1")
        stack.append(value)
    return " ".join(out)


def count_components(lines):
    n, _ = map(int, lines[0].split())
    parent = list(range(n + 1))

    def find(x):
        while parent[x] != x:
            parent[x] = parent[parent[x]]
            x = parent[x]
        return x

    for line in lines[1:]:
        u, v = map(int, line.split())
        ru, rv = find(u), find(v)
        if ru != rv:
            parent[ru] = rv
    return len({find(i) for i in range(1, n + 1)})


def bfs_distance(lines):
    n, m = map(int, lines[0].split())
    graph = {i: [] for i in range(1, n + 1)}
    for line in lines[1:1 + m]:
        u, v = map(int, line.split())
        graph[u].append(v)
        graph[v].append(u)
    s, t = map(int, lines[1 + m].split())

    dist = {s: 0}
    queue = deque([s])
    while queue:
        node = queue.popleft()
        if node == t:
            return dist[node]
        for nxt in graph[node]:
            if nxt not in dist:
                dist[nxt] = dist[node] + 1
                queue.append(nxt)
    return -1


def degrees_line(lines):
    n, m = map(int, lines[0].split())
    edges = set()
    for line in lines[1:1 + m]:
        u, v = map(int, line.split())
        if u != v:
            edges.add((min(u, v), max(u, v)))
    deg = [0] * (n + 1)
    for u, v in edges:
        deg[u] += 1
        deg[v] += 1
    return " ".join(str(deg[i]) for i in range(1, n + 1))


# ---------------------------------------------------------------- build
def yaml_quote(text):
    """Trả về khối literal YAML an toàn."""
    indented = "\n".join("  " + line for line in text.split("\n"))
    return "|\n" + indented


def build():
    if OUT.exists():
        shutil.rmtree(OUT)
    problem_dir = OUT / "problems"
    package_dir = OUT / "packages"
    problem_dir.mkdir(parents=True, exist_ok=True)
    package_dir.mkdir(parents=True, exist_ok=True)

    manifest = []
    rng = random.Random(20261202)

    for spec in PROBLEMS:
        code = spec["code"]
        folder = problem_dir / code
        test_dir = folder / "test"
        test_dir.mkdir(parents=True, exist_ok=True)
        (folder / "statement").mkdir(exist_ok=True)

        cases = []
        # test mẫu công khai
        for index, (sample_in, _) in enumerate(spec["samples"], start=1):
            cases.append((sample_in, spec["solve"](sample_in), True))

        # test sinh ngẫu nhiên
        for _ in range(spec["tests"]):
            data_in = spec["gen"](rng)
            cases.append((data_in, spec["solve"](data_in), False))

        yaml_cases = []
        for order, (data_in, data_out, is_sample) in enumerate(cases, start=1):
            (test_dir / f"{order}.in").write_text(data_in, encoding="utf-8")
            (test_dir / f"{order}.out").write_text(data_out + "\n", encoding="utf-8")
            # Khi dùng archive, đường dẫn phải tính từ gốc zip
            entry = ["- in: test/%s.in" % order, "  out: test/%s.out" % order,
                     "  points: %d" % (0 if is_sample else 1)]
            yaml_cases.append("\n".join(entry))

        total_points = max(1, sum(0 if is_sample else 1 for *_, is_sample in cases))
        init = (
            f"archive: {code}.dmoj.zip\n"
            f"test_cases:\n" + "\n".join(yaml_cases) + "\n"
            f"limits:\n"
            f"  time: {spec['limits']}\n"
            f"  memory: {spec['memory']}\n"
            f"  output: 65536\n"
            f"  short_circuit: True\n"
            f"checker: standard\n"
            f"points: {total_points}\n"
        )
        (folder / "init.yml").write_text(init, encoding="utf-8")

        # Đề bài dạng Markdown cho người đọc (hub dùng hiển thị)
        statement = (
            f"# {spec['title']}\n\n"
            f"{spec['statement']}\n\n"
            f"## Dữ liệu vào\n{spec['input_spec']}\n\n"
            f"## Kết quả ra\n{spec['output_spec']}\n\n"
            f"## Ví dụ\n"
            + "\n\n".join(f"**Input**\n```\n{sample_in or '(rỗng)'}\n```\n"
                          f"**Output**\n```\n{sample_out}\n```"
                          for sample_in, sample_out in spec["samples"])
        )
        (folder / "statement" / "problem.md").write_text(statement, encoding="utf-8")

        # Đóng gói đúng chuẩn DMOJ site
        zip_path = package_dir / f"{code}.dmoj.zip"
        with zipfile.ZipFile(zip_path, "w", zipfile.ZIP_DEFLATED) as zf:
            zf.write(folder / "init.yml", "init.yml")
            for order in range(1, len(cases) + 1):
                zf.write(test_dir / f"{order}.in", f"test/{order}.in")
                zf.write(test_dir / f"{order}.out", f"test/{order}.out")

        # DMOJ yêu cầu file archive nằm cạnh init.yml
        shutil.copy2(zip_path, folder / f"{code}.dmoj.zip")

        manifest.append({
            "code": code, "title": spec["title"], "topic": spec["topic"],
            "difficulty": spec["difficulty"], "points": total_points,
            "tests": len(cases), "samples": len(spec["samples"]),
            "statement": spec["statement"], "input_spec": spec["input_spec"],
            "output_spec": spec["output_spec"],
            "sample_io": [{"in": i, "out": o} for i, o in spec["samples"]],
            "package": f"packages/{code}.dmoj.zip",
        })

    (OUT / "manifest.json").write_text(
        json.dumps(manifest, ensure_ascii=False, indent=2), encoding="utf-8")

    topics = Counter(item["topic"] for item in manifest)
    levels = Counter(item["difficulty"] for item in manifest)
    print(f"Đã sinh {len(manifest)} bài.")
    for topic, count in topics.most_common():
        print(f"  {topic:<18} {count}")
    print("Độ khó:", dict(levels))
    print(f"Thư mục: {OUT}")


if __name__ == "__main__":
    build()
