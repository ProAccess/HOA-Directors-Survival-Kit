local syntax = dofile("docs_factory/gendocs/lua_filters/inline-symbol-syntax.lua")

local function render(part)
    return { pandoc.Span({ pandoc.Str(part.symbol) }, pandoc.Attr("", { "test-symbol" }, {
        size = tostring(part.size),
        relative = tostring(part.relative),
        color = part.color or "",
        offset = part.offset and tostring(part.offset) or ""
    })) }
end

local function process(block)
    local content, changed = syntax.transform_inlines(block.content, render)
    if changed then block.content = content; return block end
end

return { { Para = process, Plain = process, Header = process } }
