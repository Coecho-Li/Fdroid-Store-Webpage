import glob,re,io

def unescape(s):
    return bytes(s,'utf-8').decode('unicode_escape').encode('latin1').decode('utf-8')

files = sorted(glob.glob('src/**/*.php', recursive=True) + glob.glob('templates/**/*.php', recursive=True))
entries = {}  # msgid -> set(refs)
pat = re.compile(r"""\b(?:t|_)\s*\(\s*'((?:[^'\\]|\\.)*)'(?:\s*,\s*\[)?(?:.|\n)*?\)""")
# 分开扫描，t( 只取第一个参数；tn( 取前两个字符串
for f in files:
    src = open(f, encoding='utf-8').read()
    lines = src.split('\n')
    for idx, line in enumerate(lines, 1):
        for m in re.finditer(r"""\bt\(\s*'((?:[^'\\]|\\.)*)'""", line):
            entries.setdefault(m.group(1), set()).add(f'{f}:{idx}')
        for m in re.finditer(r"""\b_(?:\()\s*'((?:[^'\\]|\\.)*)'""", line):
            entries.setdefault(m.group(1), set()).add(f'{f}:{idx}')
        for m in re.finditer(r"""\btn\(\s*'((?:[^'\\]|\\.)*)'\s*,\s*'((?:[^'\\]|\\.)*)'""", line):
            entries.setdefault(m.group(1) + '\x01' + m.group(2), set()).add(f'{f}:{idx}')
# 去掉明显不是 UI 文案的项（含变量/格式化占位以外的纯符号由人工检查）
header = '''# F-Droid Store Web translation template.
# Copyright (C) 2026 F-Droid Store Web contributors
# This file is distributed under the same license as the F-Droid Store Web project.
#, fuzzy
msgid ""
msgstr ""
"Project-Id-Version: fdroid-store-web 1.0.0\\n"
"Report-Msgid-Bugs-To: https://github.com/\\n"
"POT-Creation-Date: 2026-12-19 00:00+0000\\n"
"PO-Revision-Date: YEAR-MO-DA HO:MI+ZONE\\n"
"Last-Translator: FULL NAME <EMAIL@ADDRESS>\\n"
"Language-Team: LANGUAGE <LL@li.org>\\n"
"Language: \\n"
"MIME-Version: 1.0\\n"
"Content-Type: text/plain; charset=UTF-8\\n"
"Content-Transfer-Encoding: 8bit\\n"
"Plural-Forms: nplurals=2; plural=(n != 1);\\n"
"X-Generator: fdroid-web bin/build-pot.py\\n"

'''
out = [header]
for key in sorted(entries, key=lambda k: (k.split('\x01')[0].lower(), k)):
    refs = sorted(entries[key])
    out.append('#: ' + ' '.join(refs) + '\n')
    if '\x01' in key:
        sg, pl = key.split('\x01', 1)
        out.append(f'msgid "{sg}"\nmsgid_plural "{pl}"\nmsgstr[0] ""\nmsgstr[1] ""\n\n')
    else:
        out.append(f'msgid "{key}"\nmsgstr ""\n\n')
open('locales/app.pot', 'w', encoding='utf-8').write(''.join(out))
print(len(entries), 'entries ->', 'locales/app.pot')
