# Sudoku: Candidate Solver and Puzzle Generator

This WinForms application renders a 9 by 9 Sudoku grid, keeps separate row, column, and 3 by 3 square groups, calculates candidates for empty cells, and can automatically fill cells that have exactly one candidate.

The project combines two different sources of logic:

- **Sudoku UI and solving assistance** is implemented in `Form1.cs`, `Cell.cs`, and `Extensions.cs`.
- **Complete puzzle generation** is wrapped in `Sudogen.cs`, attributed in its source comment to http://www.codeproject.com/Members/The-ANZAC.

The puzzle generator creates a completed valid Sudoku grid. `Form1` then hides a random selection of 3 to 5 cells in each row to produce the puzzle shown to the player.

---

## 1. Application Startup and Overall State

The application creates `Form1`, calls `InitializeComponent`, builds a fresh Sudoku, and registers the four main actions:

```vb
Public Sub New()
    InitializeComponent()
    InitSudoku()
    AddHandler btnPossibilities.Click, AddressOf btn_Click
    AddHandler btnReset.Click, AddressOf btn_Click
    AddHandler btnSolve.Click, AddressOf btn_Click
    AddHandler btnRestart.Click, AddressOf btn_Click
End Sub
```

The form maintains three group collections:

```vb
Public cellsByRow As New List(Of List(Of Cell))
Public cellsByCol As New List(Of List(Of Cell))
Public cellsBySqr As New List(Of List(Of Cell))
Public allCells As New List(Of Cell)
```

Together, they represent the 27 Sudoku groups: 9 rows, 9 columns, and 9 boxes.

The button dispatcher is simple:

| Button | Action |
|---|---|
| Reset | Rebuild the puzzle and generated solution |
| Possibilities | Calculate candidates without auto-solving |
| Solve | Repeatedly calculate candidates and fill singles |
| Restart | Clear editable cells but retain givens |

`btnRestart` calls `Cell.Reset` for every cell.

---

## 2. Cell Coordinates and the 3 by 3 Block Model

Each `Cell` has two coordinate systems.

The cell's position inside a block is:

```vb
Public X As Integer
Public Y As Integer

Public Sub New(number As Integer)
    Me.Number = number
    X = number Mod 3
    Y = number \ 3
End Sub
```

In `Form1`, the outer loop creates 9 block objects and the inner loop creates 9 cells in each block:

```vb
For i As Integer = 0 To 8
    Dim square As New Cell(i)
    For j As Integer = 0 To 8
        ' Create the cell at block i, inner position j.
    Next
Next
```

The block coordinates are converted to global screen coordinates in the inner `Cell` constructor:

```vb
txt = New TextBoxEx() With {
    .Left = block.X * (3 * Grid + InterGap) + X * Grid,
    .Top = block.Y * (3 * Grid + InterGap) + Y * Grid
}
```

The constants keep the visual gap and 3 by 3 grid spacing explicit:

```vb
Public Const Gap As Integer = 2
Public Const InterGap As Integer = 5
Public Const Grid As Integer = TextBoxEx.Grid + Gap
Public Const Sq As Integer = 3
```

This means block boundaries receive a 5-pixel extra gap, while individual cells remain separated by 2 pixels.

---

## 3. The Custom TextBoxEx Control

`Cell.TextBoxEx` inherits directly from `Control` instead of using a standard `TextBox`. It custom painting allows fixed values, editable values, candidate digits, focus borders, and error colours to share one control.

It stores the entered value separately:

```vb
Public Property Value As Integer?
```

`SetValue` changes it and raises `ValueChanged`:

```vb
Public Sub SetValue(v As Integer?)
    Value = v
    Text = If(v.HasValue, v.Value.ToString(), String.Empty)

    If ValueChanged IsNot Nothing Then
        RaiseEvent ValueChanged(Me, EventArgs.Empty)
    End If

    Invalidate()
End Sub
```

Keyboard handling accepts only Delete, Backspace, and numeric keys 1 through 9:

```vb
If e.KeyCode = Keys.Delete OrElse e.KeyCode = Keys.Back Then
    SetValue(Nothing)
ElseIf e.KeyValue >= 49 AndAlso e.KeyValue <= 57 Then
    SetValue(e.KeyValue - 48)
End If
```

Readonly given cells ignore the keyboard. The editable/readonly distinction is important because `Reset` can leave clue cells unchanged.

---

## 4. Painting Values, Candidates, and Focus

The custom control paints in `OnPaint`.

When a candidate list exists, each candidate is drawn in a 3 by 3 mini-grid:

```vb
For Each i As Integer In possibilities
    e.Graphics.DrawString(
        i.ToString(),
        poss,
        b,
        3 + Width \ 3 * ((i - 1) Mod 3),
        3 + Height \ 3 * ((i - 1) \ 3))
Next
```

The actual value is drawn separately, centred with a larger bold font:

```vb
Dim s As SizeF = e.Graphics.MeasureString(Text, Font)
e.Graphics.DrawString(
    Text,
    Font,
    New SolidBrush(ForeColor),
    (Width - s.Width) / 2,
    (Height - s.Height) / 2)
```

The border changes by focus:

```vb
Dim penWidth As Integer = If(Focused, 2, 1)
Dim pen As New Pen(
    If(Focused, Color.Red, Color.Black),
    penWidth)

e.Graphics.DrawRectangle(
    pen,
    Size.Pad(If(Focused, 3, 0), penWidth))
```

Readonly clues use gray foreground, editable values use the normal foreground, and invalid values use red.

---

## 5. Group Membership

As each cell is created, it is added to the relevant row, column, and square lists:

```vb
cellsByRow(square.Y * 3 + c.Y).Add(c)
cellsByCol(square.X * 3 + c.X).Add(c)
cellsBySqr(i).Add(c)
allCells.Add(c)
```

The row index for a cell is:

```text
block Y * 3 + cell Y
```

The column index is:

```text
block X * 3 + cell X
```

The extension `MyList` finds whichever group contains a cell:

```vb
Public Function MyList(
    allLists As List(Of List(Of Cell)),
    c As Cell) As List(Of Cell)

    For Each item In allLists
        If item.Contains(c) Then
            Return item
        End If
    Next
    Return Nothing
End Function
```

This makes candidate calculation and duplicate detection operate through existing groups instead of recalculating coordinates.

---

## 6. Candidate Possibilities

`ShowPossibilities` starts with the 1 through 9 values:

```vb
Dim poss As New List(Of Integer)(Cell.AllValues)
```

For each empty cell, it removes values already used in that cell's column, row, and square:

```vb
For Each c In cellsByCol.MyList(cell)
    If c.Value.HasValue Then
        poss.Remove(c.Value.Value)
    End If
Next

For Each c In cellsByRow.MyList(cell)
    If c.Value.HasValue Then
        poss.Remove(c.Value.Value)
    End If
Next

For Each c In cellsBySqr.MyList(cell)
    If c.Value.HasValue Then
        poss.Remove(c.Value.Value)
    End If
Next
```

The result is a candidate list that respects every Sudoku constraint affecting that cell.

If `autoSet` is true and exactly one candidate remains, `SetPossible` fills the cell:

```vb
If autoSet AndAlso possibilities IsNot Nothing AndAlso
   possibilities.Count = 1 Then
    txt.SetValue(possibilities(0))
Else
    txt.SetPossible(possibilities)
End If
```

The Solve button repeatedly calls this process:

```vb
Dim count As Integer = 0
Dim lastCount As Integer = ShowPossibilities(True)

Do
    lastCount = count
Loop While lastCount <> (count = ShowPossibilities(True))
```

This is not a general backtracking solver. It converges only by naked single candidates and may stop on a puzzle that requires guessing or advanced Sudoku techniques.

---

## 7. Totals and Duplicate Highlighting

The bottom and right total labels show the sum of each row or column. The sum of all valid digits in a complete row is 45.

`Extensions.Total` tracks existing values and marks duplicates:

```vb
Public Function Total(
    list As List(Of Cell),
    ByRef hasDuplicates As Boolean?) As Integer

    Dim total As Integer
    Dim existing As New List(Of Integer)

    For Each item In list
        If item.Value.HasValue Then
            total += item.Value.Value
            If existing.Contains(item.Value.Value) Then
                hasDuplicates = True
                item.Error = True
            Else
                existing.Add(item.Value.Value)
            End If
        End If
    Next

    If total = 45 Then
        hasDuplicates = False
    End If
    Return total
End Function
```

The loop has an implementation flaw: once the first duplicate is found, it sets `hasDuplicates = True` but does not mark the original existing item as an error. It also does not mark every later repeated value through a complete duplicate pass. Duplicate totals should be separated from the sum calculation in a revised implementation.

The implementation should be read conservatively: it reliably marks the first duplicate encountered and red values, but duplicate reporting logic is more complex than necessary and could be simplified.

The total label's color is:

- Green when the group sum is exactly 45.
- Red when a duplicate was found.
- Default text color when neither result is known.

Hovering a row, column, or square total highlights the corresponding group through `Highlight`.

---

## 8. Puzzle Reset and Clue Selection

`InitSudoku` clears all controls and group lists, obtains a completed solution, then randomly hides a subset.

It asks `SudoGen.GetSudokuValues` for a dictionary of the 81 solution values:

```vb
Dim values As Dictionary(Of Integer, Integer) =
    SudoGen.GetSudokuValues()
```

For each row, it chooses 3 to 5 visible clue positions:

```vb
Dim count As Integer =
    3 + New Random(DateTime.Now.Millisecond).Next(2)

For j As Integer = 0 To count - 1
    Dim place As Integer
    Do
        place = New Random(DateTime.Now.Millisecond).Next(8)
    Loop While places.Contains(place)

    wanted.Add(i * 9 + place)
Next
```

This uses separate `Random` instances seeded from the same millisecond, and `count` can contain 3 or 4 clues because `Next(2)` is exclusive.

For a wanted index:

```vb
c = New Cell(j, square, panel1, values(index))
c.txt.ReadOnly = True
```

The clue is copied from the generated solution and is marked readonly. Other cells are initially blank and editable.

`Reset` rebuilds everything. `Restart` is different:

```vb
For Each c In allCells
    c.Reset()
Next
```

`Reset` preserves readonly values and clears editable values. The actual implementation expression is:

```vb
txt.SetValue(If(txt.ReadOnly, txt.Value, Nothing))
```

---

## 9. Sudogen: Internet-Origin Completed Grid Generator

**Attribution:** `SudoGen.cs` explicitly identifies the wrapped code as originating from CodeProject member “The-ANZAC.” This is imported internet-sourced algorithm code, not original UI engine code.

The generator uses a backtracking search.

Every of 81 cells starts with every available value:

```vb
For x As Integer = 0 To Available.Length - 1
    Available(x) = New List(Of Integer)
    For i As Integer = 1 To 9
        Available(x).Add(i)
    Next
Next
```

The algorithm walks from square 0 to square 80. For each square it randomly tries values and removes a candidate after a conflict:

```vb
Dim i As Integer = GetRan(0, Available(c).Count - 1)
Dim z As Integer = Available(c)(i)

If Conflicts(Squares, Item(c, z)) = False Then
    Squares(c) = Item(c, z)
    Available(c).RemoveAt(i)
    c += 1
Else
    Available(c).RemoveAt(i)
End If
```

If every candidate for a square failed, it restores 1 through 9 and backs up:

```vb
For y As Integer = 1 To 9
    Available(c).Add(y)
Next

Squares(c - 1) = default(Square)
c -= 1
```

The conflict test compares Across, Down, and Region fields:

```vb
If (s.Across <> 0 AndAlso s.Across = test.Across) OrElse
   (s.Down <> 0 AndAlso s.Down = test.Down) OrElse
   (s.Region <> 0 AndAlso s.Region = test.Region) Then

    If s.Value = test.Value Then
        Return True
    End If
End If
```

The `Item` helper computes the 1-based row and column and uses them to identify the 3 by 3 region:

```vb
n += 1
Across = GetAcrossFromNumber(n)
Down = GetDownFromNumber(n)
Region = GetRegionFromNumber(n)
Value = v
Index = n - 1
```

Rows and columns are never allowed to duplicate a value, and regions use the same check.

After 81 successful placements, each generated `Square` is copied to the static `Sudoku` list.

`GetSudokuValues` then converts region-based square values into dictionary indexes:

```vb
values.Add(
    (item.Region - 1) * 9 +
    ((item.Down - 1) Mod 3) * 3 +
    ((item.Across - 1) Mod 3),
    item.Value)
```

The dictionary is keyed 0 through 80 in row-major UI order.

---

## 10. Known Limits and Maintenance Notes

The application has several practical limitations.

### Puzzle uniqueness

The generator creates a complete valid solution and removes 3 to 5 values per row. It does not verify that the resulting puzzle has exactly one solution. The UI and solver have no uniqueness validation.

### Random clue selection

Multiple `Random` instances are created using millisecond values. This can repeat patterns, and the clue count and positions are not guaranteed to be stable or varied.

### Solver scope

`Solve` only fills naked singles. It does not use hidden singles, pairs, triples, or backtracking.

### Duplicate totals

`Total` can mark duplicates but does not independently mark every duplicate if two or more repeated values occur in the same group. It is also a sum validator, not a complete Sudoku validator.

### External algorithm attribution

The Sudogen wrapper should retain its source attribution and license review if it is redistributed. The source comment is insufficient to establish reuse permission or compatibility details.

### Region mapping

The `Sudogen` code stores both row/column and region values. `GetSudokuValues` converts these values back into `Form1`'s 81-cell dictionary layout. Keeping this conversion explicit is important because the UI uses block-major construction but stores cells in row-major dictionaries.

The overall architecture is compact: `SudoGen` produces a valid solution, `InitSudoku` creates a partial puzzle, `Cell` renders and edits each square, `Form1` maintains three sets of groups, and `Extensions` supplies candidate, duplicate, and highlighting helpers.