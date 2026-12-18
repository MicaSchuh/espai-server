
package app.espai.search;

import app.espai.model.FieldType;
import java.util.LinkedList;
import java.util.List;
import java.util.Objects;

/**
 *
 * @author rborowski
 */
public class SearchFacet {

  private String name;
  private String label;
  private FieldType fieldType;
  private List<SearchFacetValue> available = new LinkedList<>();
  private List<String> selected = new LinkedList<>();

  //<editor-fold defaultstate="collapsed" desc="Getters and Setters">
  /**
   * @return the name
   */
  public String getName() {
    return name;
  }

  /**
   * @param name the name to set
   */
  public void setName(String name) {
    this.name = name;
  }

  /**
   * @return the label
   */
  public String getLabel() {
    return label;
  }

  /**
   * @param label the label to set
   */
  public void setLabel(String label) {
    this.label = label;
  }

  /**
   * @return the fieldType
   */
  public FieldType getFieldType() {
    return fieldType;
  }

  /**
   * @param fieldType the fieldType to set
   */
  public void setFieldType(FieldType fieldType) {
    this.fieldType = fieldType;
  }

  /**
   * @return the available
   */
  public List<SearchFacetValue> getAvailable() {
    return available;
  }

  /**
   * @param available the available to set
   */
  public void setAvailable(List<SearchFacetValue> available) {
    this.available = available;
  }

  /**
   * @return the selected
   */
  public List<String> getSelected() {
    return selected;
  }

  /**
   * @param selected the selected to set
   */
  public void setSelected(List<String> selected) {
    this.selected = selected;
  }
  //</editor-fold>
  
  @Override
  public boolean equals(Object o) {
    return o != null 
            && o instanceof SearchFacet f 
            && f.getName() != null 
            && Objects.equals(f.getName(), name);
  }

  @Override
  public int hashCode() {
    int hash = 7;
    hash = 61 * hash + Objects.hashCode(this.name);
    return hash;
  }

}
