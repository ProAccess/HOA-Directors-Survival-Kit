local next_id = 900000

function Str(inline)
    if inline.text ~= "☐" then
        return nil
    end
    next_id = next_id + 1
    local id = tostring(next_id)
    return {
        pandoc.RawInline("openxml", '<w:bookmarkStart w:id="' .. id .. '" w:name="HOATestSymbol"/>'),
        inline,
        pandoc.RawInline("openxml", '<w:bookmarkEnd w:id="' .. id .. '"/>')
    }
end
