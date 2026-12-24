function autocomplete(input, suggestService) {
  var currentFocus;
  let latestLookup = 0;
  input.addEventListener("input", async function () {
    const lookup = ++latestLookup;
    closeAllLists();
    const keyword = this.value.trim();
    if (keyword.length < 3) {
      return;
    }

    let docs;
    try {
      const url = new URL(suggestService, window.location.href);
      url.searchParams.set("q", keyword);
      const response = await fetch(url, {mode: "cors", cache: "no-cache"});
      const data = response.ok ? await response.json() : null;
      docs = data?.response?.docs;
    } catch {
      // The school address can still be entered manually.
      return;
    }
    if (lookup !== latestLookup || document.activeElement !== input || !Array.isArray(docs)) {
      return;
    }
    docs = docs.filter(doc => doc && typeof doc.name === "string" && doc.name.trim());
    if (docs.length === 0) return;

    currentFocus = -1;
    const listWrapper = document.createElement("div");
    listWrapper.setAttribute("id", this.id + "autocomplete-list");
    listWrapper.setAttribute("class", "autocomplete-items");
    this.parentNode.appendChild(listWrapper);

    for (const doc of docs) {
      const listItem = document.createElement("div");
      const name = document.createElement("strong");
      name.textContent = doc.name;
      listItem.append(name, document.createElement("br"), doc.address || "",
          document.createElement("br"), [doc.postcode, doc.city].filter(Boolean).join(" "));
      listItem.dataset.name = doc.name;
      listItem.dataset.address = doc.address || "";
      listItem.dataset.postcode = doc.postcode || "";
      listItem.dataset.city = doc.city || "";
      listItem.dataset.schoolType = doc.school_type || "";

      listItem.addEventListener("click", function () {
        input.value = this.dataset.name;
        document.getElementById("address").value = this.dataset.address;
        document.getElementById("postcode").value = this.dataset.postcode;
        document.getElementById("city").value = this.dataset.city;
        const schoolType = document.getElementById("Schultyp") || document.getElementById("schooltype");
        if (schoolType && this.dataset.schoolType
            && (!schoolType.options || [...schoolType.options].some(option => option.value === this.dataset.schoolType))) {
          schoolType.value = this.dataset.schoolType;
        }
        
        closeAllLists();
      });

      listWrapper.append(listItem);
    }
  });
  /*execute a function presses a key on the keyboard:*/
  input.addEventListener("keydown", function (e) {
    var x = document.getElementById(this.id + "autocomplete-list");
    if (x)
      x = x.getElementsByTagName("div");
    if (e.keyCode == 40) {
      /*If the arrow DOWN key is pressed,
       increase the currentFocus variable:*/
      currentFocus++;
      /*and and make the current item more visible:*/
      addActive(x);
    } else if (e.keyCode == 38) { //up
      /*If the arrow UP key is pressed,
       decrease the currentFocus variable:*/
      currentFocus--;
      /*and and make the current item more visible:*/
      addActive(x);
    } else if (e.keyCode == 13 && x && x.length) {
      /*If the ENTER key is pressed, prevent the form from being submitted,*/
      e.preventDefault();
      if (currentFocus > -1) {
        /*and simulate a click on the "active" item:*/
        x[currentFocus]?.click();
      }
    } else if (e.keyCode == 9 || e.keyCode == 27) {
      latestLookup++;
      closeAllLists();
    }
  });
  function addActive(x) {
    /*a function to classify an item as "active":*/
    if (!x || !x.length)
      return false;
    /*start by removing the "active" class on all items:*/
    removeActive(x);
    if (currentFocus >= x.length)
      currentFocus = 0;
    if (currentFocus < 0)
      currentFocus = (x.length - 1);
    /*add class "autocomplete-active":*/
    x[currentFocus].classList.add("autocomplete-active");
  }
  function removeActive(x) {
    /*a function to remove the "active" class from all autocomplete items:*/
    for (var i = 0; i < x.length; i++) {
      x[i].classList.remove("autocomplete-active");
    }
  }
  function closeAllLists(elmnt) {
    /*close all autocomplete lists in the document,
     except the one passed as an argument:*/
    var x = document.getElementsByClassName("autocomplete-items");
    for (var i = 0; i < x.length; i++) {
      if (elmnt != x[i] && elmnt != input) {
        x[i].parentNode.removeChild(x[i]);
      }
    }
  }
  /*execute a function when someone clicks in the document:*/
  document.addEventListener("click", function (e) {
    closeAllLists(e.target);
  });
}
