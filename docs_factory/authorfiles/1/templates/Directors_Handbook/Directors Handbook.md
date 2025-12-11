{requireOnce("calculated_values.md")}
Streets: {streets}
IfThen street: {ifThen(streets > 0, "more than zero", "zero or less")}
conditionalPlural("streets", 2, "street", ", ")}
Conditional streets: {conditionalPlural("streets", 2, "street", ", ") + ifThen(streets > 0, " curbs, ", "") + "sidewalks, "}
Conditional text: {conditionalPlural("num_homes", 2, "home", ".")}

{conditionalPlural("streets", 2, "street", ", ") + ifThen(streets > 0, " curbs, ", "")}

{requireOnce("Directors Handbook introduction.md")}

\newpage

{requireOnce("Directors Handbook core.md")}
{ifThen(condition, "Text_if_true", "Text_if_false")}