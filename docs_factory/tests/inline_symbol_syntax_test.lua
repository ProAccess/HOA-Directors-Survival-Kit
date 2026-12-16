local syntax = dofile("docs_factory/gendocs/lua_filters/inline-symbol-syntax.lua")
local count = 0
local function check(label, condition)
    assert(condition, label)
    count = count + 1
    print("PASS " .. label)
end

for _, suffix in ipairs({ "(1.3)", "(1.3x)", "(s1.3)", "(s1.3x)", "(s1.3em)" }) do
    local parts = assert(syntax.parse("☐" .. suffix))
    check("relative " .. suffix, #parts == 1 and parts[1].size == 1.3 and parts[1].relative)
end
local parts = assert(syntax.parse("A☐(s1.4x,c#336699,y-2px)B☑(s12pt)☒▢"))
check("combined options", parts[2].symbol == "☐" and parts[2].size == 1.4
    and parts[2].color == "#336699" and parts[2].offset == -2)
check("absolute point size", parts[4].symbol == "☑" and parts[4].size == 12 and not parts[4].relative)
check("default and adjacent symbols", parts[5].symbol == "☒" and parts[5].size == 1.15
    and parts[6].symbol == "▢" and parts[6].relative)
parts = assert(syntax.parse("☐(c#336699)☐(y-2px)☐(1.2x)"))
check("color-only and offset-only options retain default size", parts[1].size == 1.15 and parts[2].size == 1.15)
check("explicit previous default is unchanged", parts[3].size == 1.2)
local config = os.tmpname()
local function write_config(text)
    local file = assert(io.open(config, "w"))
    assert(file:write(text))
    assert(file:close())
end
write_config("1.35\n")
check("numeric configuration can be changed", syntax.load_default_size(config) == 1.35)
for _, value in ipairs({ "0", "-1", "101", "null", '"1.15"', "01.15", "1.", "1.2 trailing" }) do
    write_config(value)
    local ok, err = pcall(syntax.load_default_size, config)
    check("invalid configuration rejected: " .. value, not ok and tostring(err):find("HOA_INLINE_SYMBOL_CONFIG_ERROR:", 1, true))
end
assert(os.remove(config))
local ok, err = pcall(syntax.load_default_size, config)
check("missing configuration rejected", not ok and tostring(err):find("HOA_INLINE_SYMBOL_CONFIG_ERROR:", 1, true))
parts = assert(syntax.parse("☐(optional)"))
check("ordinary parenthetical preserved", parts[1].symbol == "☐" and parts[2].text == "(optional)")
parts = assert(syntax.parse("☐(optional,please)"))
check("ordinary parenthetical with comma preserved", parts[2].text == "(optional,please)")
parts = assert(syntax.parse("nothing"))
check("ordinary text preserved", #parts == 1 and parts[1].text == "nothing")

for _, input in ipairs({
    "☐(s0)", "☐(s-1)", "☐(c#123)", "☐(y-2em)", "☐(1.2,1.3)",
    "☐(s12pt,c#123456,c#abcdef)", "☐(1.2,)", "☐(1.2", "☐(12pt)",
    "☐(101x)", "☐(y1001px)", "☐(1.2,bogus)"
}) do
    local parsed, err = syntax.parse(input)
    check("reject " .. input, parsed == nil and type(err) == "string" and #err > 0)
end
print(count .. " checks passed")
