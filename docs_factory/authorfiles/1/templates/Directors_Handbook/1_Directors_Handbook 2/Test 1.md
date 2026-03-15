{requireOnce("calculated_values.md")}

{conditionalPlural("streets", 2, "street", ", ")}
{ifThen(streets > 0, " curbs, ", "")}
{"sidewalks, "}

{conditionalPlural("streets", 2, "street", ", ") + ifThen(streets > 0, " curbs, ", "") + "sidewalks, "}
